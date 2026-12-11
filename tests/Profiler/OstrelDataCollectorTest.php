<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Profiler;

use Ostrel\Attribute\HttpMethodRoute;
use Ostrel\DependencyInjection\Compiler\DataCollectorPass;
use Ostrel\Profiler\OstrelDataCollector;
use Ostrel\Tests\Fixtures\Dto\BookFilter;
use Ostrel\Tests\Fixtures\Error\MappedProblem;
use Ostrel\Tests\Fixtures\Error\OutOfStock;
use Ostrel\Tests\Fixtures\Handler\ListBooksHandler;
use Ostrel\Tests\Fixtures\TestKernel;
use Ostrel\Tests\Fixtures\View\BookOutput;
use Ostrel\Tests\Fixtures\View\BookView;
use Ostrel\View\FormatNegotiator;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ViewEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\HttpKernel\Profiler\Profiler;
use Symfony\Component\VarDumper\Cloner\Data;
use Symfony\Component\VarDumper\Dumper\CliDumper;

/**
 * The Ostrel panel of the profiler (ADR 0016).
 */
final class OstrelDataCollectorTest extends KernelTestCase
{
    public function testControllerRoute(): void
    {
        $collector = self::profile('/view/book', 'application/xml');

        self::assertSame('Get', $collector->getRoute()['attribute'] ?? null);
        self::assertNull($collector->getRoute()['dto'] ?? null);
        self::assertStringContainsString('ViewController::book', (string) ($collector->getRoute()['controller'] ?? null));
        self::assertSame([
            'accept' => 'application/xml',
            'mediaTypes' => ['application/json', 'application/xml'],
            'fixed' => false,
            'format' => 'xml',
            'mediaType' => 'application/xml',
        ], $collector->getNegotiation());
        $result = $collector->getResult();
        self::assertNotNull($result);
        self::assertSame(BookView::class, $result['type']);
        self::assertStringContainsString('title: "Dune"', self::dump($result['value']));
        self::assertNull($collector->getCollection());
        self::assertNull($collector->getProblem());
    }

    /**
     * @return iterable<string, array{string, string, int, string}>
     */
    public static function statusProvider(): iterable
    {
        yield 'default' => ['GET', '/view/book', 200, 'Default 200'];
        yield 'route argument' => ['POST', '/view/books', 201, '"status" argument of the route'];
        yield 'route argument over #[Serialize]' => ['GET', '/view/explicit-with-status', 203, '"status" argument of the route'];
        yield '#[Serialize]' => ['GET', '/view/explicit', 202, 'Code of the #[Serialize] attribute'];
        yield 'null result' => ['DELETE', '/view/books/1', 204, 'Implicit 204 of a null result'];
        yield 'response' => ['GET', '/view/response', 200, 'Response returned by the controller or set by a listener'];
        yield 'error' => ['GET', '/errors/out-of-stock', 409, 'Error'];
    }

    #[DataProvider('statusProvider')]
    public function testStatusSource(string $method, string $uri, int $code, string $source): void
    {
        self::assertSame(['code' => $code, 'source' => $source, 'error' => 'Error' === $source], self::profile($uri, method: $method)->getStatus());
    }

    public function testReturnedResponseHasNoResult(): void
    {
        self::assertNull(self::profile('/view/response')->getResult());
        self::assertSame('null', self::profile('/view/books/1', method: 'DELETE')->getResult()['type'] ?? null);
    }

    public function testFormatFixedByTheRoute(): void
    {
        $negotiation = self::profile('/view/fixed-format')->getNegotiation();

        self::assertTrue($negotiation['fixed'] ?? null);
        self::assertSame('xml', $negotiation['format'] ?? null);
    }

    public function testUnacceptableFormat(): void
    {
        $collector = self::profile('/view/book', 'text/html');

        self::assertSame(406, $collector->getStatus()['code'] ?? null);
        self::assertNull($collector->getNegotiation()['format'] ?? null);
        self::assertNotNull($collector->getProblem());
    }

    public function testListDeclaredOnADto(): void
    {
        $collector = self::profile('/dto/books?author=Herbert&page=2');

        self::assertSame('GetList', $collector->getRoute()['attribute'] ?? null);
        self::assertSame(BookFilter::class, $collector->getRoute()['dto'] ?? null);
        self::assertStringContainsString(ListBooksHandler::class, (string) ($collector->getRoute()['controller'] ?? null));
        self::assertSame(['page' => 2, 'itemsPerPage' => 2, 'totalItems' => 3, 'totalPages' => 2], $collector->getCollection()['pagination'] ?? null);
        self::assertStringContainsString('author: "Herbert"', self::dump($collector->getCollection()['filters']['filter'] ?? null));
        // The page returned by the handler, not the envelope
        self::assertStringContainsString('title: "God Emperor of Dune"', self::dump($collector->getResult()['value'] ?? null));
    }

    public function testCursorList(): void
    {
        $collection = self::profile('/lists/cursor?cursor=2')->getCollection();

        self::assertNull($collection['pagination'] ?? null);
        self::assertSame(['cursor' => '2', 'itemsPerPage' => 2, 'next' => true, 'previous' => true], $collection['cursor'] ?? null);
    }

    public function testApiVersion(): void
    {
        $route = self::profile('/v1/books/1', environment: 'profiler_versioning')->getRoute();

        self::assertSame('1', $route['version'] ?? null);
        self::assertSame(['since' => '2026-12-01', 'sunset' => '2027-06-30', 'link' => 'https://example.com/v2'], $route['deprecation'] ?? null);
        self::assertNull(self::profile('/v2/books/1', environment: 'profiler_versioning')->getRoute()['deprecation'] ?? null);

        $kernel = self::bootKernel(['environment' => 'profiler_versioning']);
        $token = (string) self::handle($kernel, '/v1/books/1')->headers->get('X-Debug-Token');
        $text = strip_tags((string) $kernel->handle(Request::create('/_profiler/'.$token.'?panel=ostrel'))->getContent());
        self::assertStringContainsString('API version', $text);
        self::assertStringContainsString('since 2026-12-01, sunset on 2027-06-30', $text);
    }

    public function testSortOrder(): void
    {
        self::assertSame(['title' => 'Ascending', 'year' => 'Descending'], self::profile('/lists/sorted?sort=title,-year')->getCollection()['sort'] ?? null);
        self::assertSame(['year' => 'Descending'], self::profile('/lists/sorted')->getCollection()['sort'] ?? null);
    }

    public function testMappedResultKeepsTheSourceObjects(): void
    {
        $result = self::profile('/lists/mapped')->getResult();

        self::assertNotNull($result);
        self::assertSame(BookOutput::class, $result['map']);
        self::assertStringNotContainsString('BookOutput', self::dump($result['value']));
    }

    /**
     * @return iterable<string, array{string, int, class-string<\Throwable>, string}>
     */
    public static function problemProvider(): iterable
    {
        yield '#[Problem]' => ['/errors/out-of-stock', 409, OutOfStock::class, '#[Problem] attribute'];
        yield 'framework.exceptions' => ['/errors/mapped', 418, MappedProblem::class, '"framework.exceptions" configuration'];
        yield 'HTTP exception' => ['/errors/not-found', 404, NotFoundHttpException::class, 'The exception itself'];
        yield 'other exception' => ['/errors/runtime', 500, \RuntimeException::class, 'Default 500'];
    }

    /**
     * @param class-string<\Throwable> $exception
     */
    #[DataProvider('problemProvider')]
    public function testProblemOrigin(string $uri, int $status, string $exception, string $origin): void
    {
        $collector = self::profile($uri);

        self::assertSame($status, $collector->getStatus()['code'] ?? null);
        $problem = $collector->getProblem();
        self::assertNotNull($problem);
        self::assertSame($exception, $problem['exception']);
        self::assertSame($origin, $problem['statusOrigin']);
        self::assertStringStartsWith('urn:uuid:', $problem['members']['instance'] ?? '');
    }

    public function testProblemInXml(): void
    {
        $collector = self::profile('/errors/out-of-stock-instance', 'application/xml');

        self::assertSame('application/problem+xml', $collector->getMediaType());
        self::assertSame([
            'type' => 'https://api.example.com/problems/out-of-stock',
            'title' => 'Out of stock',
            'detail' => 'Product B-42 is out of stock.',
            'instance' => '/orders/42',
        ], $collector->getProblem()['members'] ?? null);
    }

    public function testProblemWithoutARoute(): void
    {
        $collector = self::profile('/missing');

        self::assertTrue($collector->isRelevant());
        self::assertNull($collector->getRoute());
        self::assertSame(404, $collector->getStatus()['code'] ?? null);
        self::assertNotNull($collector->getProblem());
    }

    public function testErrorsDisabled(): void
    {
        self::assertNull(self::profile('/errors/out-of-stock', environment: 'profiler_no_errors')->getProblem());
        self::assertFalse(self::profile('/missing', environment: 'profiler_no_errors')->isRelevant());
    }

    public function testOtherRoutesAreIgnored(): void
    {
        self::assertFalse(self::profile('/books/1/cover')->isRelevant());
    }

    public function testCopyKeepsNestedObjectsAndIgnoresLaterChanges(): void
    {
        $result = (object) ['child' => (object) ['child' => (object) ['name' => 'before']]];
        $collector = self::capture($result, static function () use ($result): void {
            $result->child->child->name = 'after';
        });

        self::assertStringContainsString('"name": "before"', self::dump($collector->getResult()['value'] ?? null));
    }

    public function testCopyIsLimited(): void
    {
        $dump = self::dump(self::capture(['text' => str_repeat('a', 5000), 'items' => range(1, 5000)])->getResult()['value'] ?? null);

        self::assertStringNotContainsString(str_repeat('a', 1001), $dump);
        self::assertStringNotContainsString('=> 2000', $dump);
    }

    public function testCopyDoesNotInitializeLazyObjects(): void
    {
        $class = new \ReflectionClass(BookView::class);
        $ghost = $class->newLazyGhost(static function (BookView $book): void {
            self::fail('The lazy ghost was initialized.');
        });
        $proxy = $class->newLazyProxy(static function (BookView $book): BookView {
            self::fail('The lazy proxy was initialized.');
        });

        self::capture([$ghost, $proxy]);

        self::assertTrue($class->isUninitializedLazyObject($ghost));
        self::assertTrue($class->isUninitializedLazyObject($proxy));
    }

    public function testCopyDoesNotConsumeGenerators(): void
    {
        $generator = (static function (): \Generator {
            yield 1;
            yield 2;
        })();

        self::capture($generator);

        self::assertSame([1, 2], iterator_to_array($generator));
    }

    /**
     * @return iterable<string, array{string, string|null, list<string>}>
     */
    public static function renderProvider(): iterable
    {
        yield 'controller' => ['/view/book', null, ['Default 200', '#[Get]', 'Controller result', 'Dune']];
        yield 'list on a DTO' => ['/dto/books?author=Herbert&page=2', null, ['#[GetList]', 'Declared on the DTO', '2 of 2', 'Herbert', 'God Emperor of Dune']];
        yield 'sorted list' => ['/lists/sorted?sort=title,-year', null, ['title (ascending), year (descending)']];
        yield 'list without pagination' => ['/lists/plain', null, ['Paginated', 'Applied sort']];
        yield 'cursor list' => ['/lists/cursor', null, ['by cursor', 'none, first page', 'Next page']];
        yield 'mapped list' => ['/lists/mapped', null, ['Mapped to', 'BookOutput']];
        yield 'response' => ['/view/response', null, ['there is no result to serialize']];
        yield 'fixed format' => ['/view/fixed-format', null, ['fixed by the route']];
        yield 'not acceptable' => ['/view/book', 'text/html', ['none is acceptable']];
        yield 'problem' => ['/errors/out-of-stock', null, ['urn:uuid:', 'OutOfStock', '#[Problem] attribute', 'failed before a result']];
        yield 'problem without a route' => ['/missing', null, ['The exception itself']];
        yield 'other route' => ['/books/1/cover', null, ['not handled by an Ostrel route']];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('renderProvider')]
    public function testPanelAndToolbarAreRendered(string $uri, ?string $accept, array $expected): void
    {
        $kernel = self::bootKernel(['environment' => 'profiler']);
        $response = self::handle($kernel, $uri, $accept);
        $token = (string) $response->headers->get('X-Debug-Token');

        $panel = $kernel->handle(Request::create('/_profiler/'.$token.'?panel=ostrel'));
        self::assertSame(200, $panel->getStatusCode());
        $html = preg_replace('#<(script|style)\b.*?</\1>#s', '', (string) $panel->getContent());
        $text = html_entity_decode(strip_tags((string) $html));
        foreach ($expected as $string) {
            self::assertStringContainsString($string, $text);
        }

        $toolbar = $kernel->handle(Request::create('/_wdt/'.$token));
        self::assertSame(200, $toolbar->getStatusCode());
        $block = 'sf-toolbar-block-ostrel';
        if ('/books/1/cover' === $uri) {
            self::assertStringNotContainsString($block, (string) $toolbar->getContent());
        } else {
            self::assertStringContainsString($block, (string) $toolbar->getContent());
        }
    }

    public function testCollectorIsOnlyRegisteredWithTheProfiler(): void
    {
        self::assertArrayNotHasKey(DataCollectorPass::COLLECTOR_ID, new TestKernel('test', false)->serviceDefinitions());
        self::assertArrayHasKey(DataCollectorPass::COLLECTOR_ID, new TestKernel('profiler', false)->serviceDefinitions());
    }

    /**
     * Handles a request and reads its profile back from the storage.
     */
    private static function profile(string $uri, ?string $accept = null, string $method = 'GET', string $environment = 'profiler'): OstrelDataCollector
    {
        $kernel = self::bootKernel(['environment' => $environment]);
        $response = self::handle($kernel, $uri, $accept, $method);

        $profiler = self::getContainer()->get('profiler');
        self::assertInstanceOf(Profiler::class, $profiler);
        $collector = $profiler->loadProfileFromResponse($response)?->getCollector('ostrel');
        self::assertInstanceOf(OstrelDataCollector::class, $collector);

        return $collector;
    }

    private static function handle(KernelInterface $kernel, string $uri, ?string $accept = null, string $method = 'GET'): Response
    {
        $request = Request::create($uri, $method);
        // Request::create() sends a browser-like Accept header by default
        $request->headers->remove('Accept');
        if (null !== $accept) {
            $request->headers->set('Accept', $accept);
        }

        $response = $kernel->handle($request);
        // Profiles are stored on termination
        self::assertInstanceOf(TestKernel::class, $kernel);
        $kernel->terminate($request, $response);

        return $response;
    }

    /**
     * Captures a controller result without the rest of the request.
     *
     * @param (\Closure(): void)|null $then Runs between the capture and the collection
     */
    private static function capture(mixed $result, ?\Closure $then = null): OstrelDataCollector
    {
        $collector = new OstrelDataCollector(new FormatNegotiator(['json']));
        $request = new Request(attributes: [HttpMethodRoute::STATUS_DEFAULT => null]);

        $collector->onKernelView(new ViewEvent(self::createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST, $result));
        null === $then ?: $then();
        $collector->collect($request, new Response());

        return $collector;
    }

    private static function dump(?Data $data): string
    {
        self::assertNotNull($data);

        return (string) new CliDumper()->dump($data, true);
    }
}
