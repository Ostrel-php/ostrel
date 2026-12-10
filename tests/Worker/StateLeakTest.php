<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Worker;

use Ostrel\Profiler\OstrelDataCollector;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\HttpKernel\Profiler\Profiler;
use Symfony\Component\HttpKernel\TerminableInterface;

/**
 * Successive requests to the same kernel, which resets its services between
 * main requests like the FrankenPHP worker runner (ADR 0004).
 *
 * Each scenario checks that a request inherits nothing from the previous one.
 */
final class StateLeakTest extends KernelTestCase
{
    private const string UUID = '/^urn:uuid:[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';

    public function testCorrelationIdentifiersAreNotShared(): void
    {
        $kernel = self::bootKernel(['debug' => false]);

        $first = self::json(self::handle($kernel, '/errors/out-of-stock'));
        $second = self::json(self::handle($kernel, '/errors/out-of-stock'));

        self::assertIsString($first['instance'] ?? null);
        self::assertIsString($second['instance'] ?? null);
        self::assertMatchesRegularExpression(self::UUID, $first['instance']);
        self::assertMatchesRegularExpression(self::UUID, $second['instance']);
        self::assertNotSame($first['instance'], $second['instance']);
    }

    public function testInstanceProvidedByAnExceptionDoesNotLeak(): void
    {
        $kernel = self::bootKernel(['debug' => false]);

        self::assertSame('/orders/42', self::json(self::handle($kernel, '/errors/out-of-stock-instance'))['instance'] ?? null);

        $next = self::json(self::handle($kernel, '/errors/out-of-stock'));
        self::assertIsString($next['instance'] ?? null);
        self::assertMatchesRegularExpression(self::UUID, $next['instance']);
    }

    public function testSuccessAfterAnErrorIsUnaffected(): void
    {
        $kernel = self::bootKernel(['debug' => false]);

        self::assertSame(409, self::handle($kernel, '/errors/out-of-stock')->getStatusCode());

        $response = self::handle($kernel, '/view/book');
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('{"title":"Dune"}', $response->getContent());
    }

    public function testNegotiatedFormatIsNotShared(): void
    {
        $kernel = self::bootKernel();

        self::assertSame('application/xml', self::handle($kernel, '/view/book', 'application/xml')->headers->get('Content-Type'));
        self::assertSame('application/json', self::handle($kernel, '/view/book')->headers->get('Content-Type'));
        // Errors are negotiated per request too
        self::assertSame('application/problem+xml', self::handle($kernel, '/errors/out-of-stock', 'application/xml')->headers->get('Content-Type'));
        self::assertSame('application/problem+json', self::handle($kernel, '/errors/out-of-stock')->headers->get('Content-Type'));
    }

    public function testStatusCodeIsNotShared(): void
    {
        $kernel = self::bootKernel();

        self::assertSame(201, self::handle($kernel, '/view/books', method: 'POST')->getStatusCode());
        self::assertSame(200, self::handle($kernel, '/view/book')->getStatusCode());
        self::assertSame(204, self::handle($kernel, '/view/books/1', method: 'DELETE')->getStatusCode());
        self::assertSame(200, self::handle($kernel, '/view/book')->getStatusCode());
    }

    public function testPaginationLinksDoNotKeepThePreviousQuery(): void
    {
        $kernel = self::bootKernel();

        $filtered = self::json(self::handle($kernel, '/lists/books?page=2&itemsPerPage=5&q=dune'));
        self::assertSame('/lists/books?page=2&itemsPerPage=5&q=dune', self::links($filtered)['self'] ?? null);

        $plain = self::json(self::handle($kernel, '/lists/books'));
        self::assertSame(['self' => '/lists/books?page=1', 'first' => '/lists/books?page=1', 'next' => '/lists/books?page=2', 'last' => '/lists/books?page=3'], self::links($plain));
        self::assertSame(['page' => 1, 'itemsPerPage' => 10, 'totalItems' => 25, 'totalPages' => 3], $plain['pagination'] ?? null);
    }

    public function testSortOrderIsNotShared(): void
    {
        $kernel = self::bootKernel();

        self::assertSame(['title Ascending', 'year Ascending'], self::json(self::handle($kernel, '/lists/sorted?sort=title,year'))['items'] ?? null);
        self::assertSame(['year Descending'], self::json(self::handle($kernel, '/lists/sorted'))['items'] ?? null);
        self::assertSame(400, self::handle($kernel, '/lists/sorted?sort=unknown')->getStatusCode());
        self::assertSame(['year Descending'], self::json(self::handle($kernel, '/lists/sorted'))['items'] ?? null);
    }

    public function testErrorScopeIsAppliedToEachRequest(): void
    {
        $kernel = self::bootKernel(['environment' => 'api_paths', 'debug' => false]);

        self::assertSame('application/problem+json', self::handle($kernel, '/view/missing')->headers->get('Content-Type'));
        self::assertStringNotContainsString('problem', (string) self::handle($kernel, '/errors/out-of-stock', 'text/html')->headers->get('Content-Type'));
        self::assertSame('application/problem+json', self::handle($kernel, '/view/missing')->headers->get('Content-Type'));
    }

    public function testOpenApiDocumentIsStable(): void
    {
        $kernel = self::bootKernel(['environment' => 'openapi']);

        $first = self::handle($kernel, '/openapi.json');
        self::assertSame(404, self::handle($kernel, '/library/missing')->getStatusCode());
        $second = self::handle($kernel, '/openapi.json');

        self::assertSame(200, $second->getStatusCode());
        self::assertSame($first->getContent(), $second->getContent());
    }

    public function testProfiledRequestsDoNotShareTheirData(): void
    {
        $kernel = self::bootKernel(['environment' => 'profiler']);

        $list = self::collector(self::handle($kernel, '/dto/books?author=Herbert&page=2'));
        $error = self::collector(self::handle($kernel, '/errors/out-of-stock'));
        $response = self::collector(self::handle($kernel, '/view/response'));

        self::assertNotNull($list->getResult());
        self::assertNotNull($list->getCollection());
        self::assertNull($list->getProblem());

        self::assertNotNull($error->getProblem());
        self::assertNull($error->getResult());
        self::assertNull($error->getCollection());

        self::assertNull($response->getProblem());
        self::assertNull($response->getResult());
        self::assertFalse($response->getStatus()['error'] ?? null);
    }

    /**
     * Handles a main request and terminates it, like the worker runner.
     */
    private static function handle(KernelInterface $kernel, string $uri, ?string $accept = null, string $method = 'GET'): Response
    {
        $request = Request::create($uri, $method);
        // Request::create() sends a browser-like Accept header by default
        $request->headers->remove('Accept');
        if (null !== $accept) {
            $request->headers->set('Accept', $accept);
        }

        $response = $kernel->handle($request, HttpKernelInterface::MAIN_REQUEST, true);
        if ($kernel instanceof TerminableInterface) {
            $kernel->terminate($request, $response);
        }

        return $response;
    }

    private static function collector(Response $response): OstrelDataCollector
    {
        $profiler = self::getContainer()->get('profiler');
        self::assertInstanceOf(Profiler::class, $profiler);
        $collector = $profiler->loadProfileFromResponse($response)?->getCollector('ostrel');
        self::assertInstanceOf(OstrelDataCollector::class, $collector);

        return $collector;
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function json(Response $response): array
    {
        $decoded = json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        return $decoded;
    }

    /**
     * @param array<array-key, mixed> $body
     *
     * @return array<array-key, mixed>
     */
    private static function links(array $body): array
    {
        self::assertIsArray($body['links'] ?? null);

        return $body['links'];
    }
}
