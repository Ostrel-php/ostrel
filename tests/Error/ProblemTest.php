<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Error;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class ProblemTest extends KernelTestCase
{
    private const string UUID = '/^urn:uuid:[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';

    public function testProblemDeclaredOnTheException(): void
    {
        $response = self::request('GET', '/errors/out-of-stock', debug: false);
        $problem = self::problem($response);

        self::assertSame(409, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
        self::assertSame(['Accept'], $response->getVary());
        self::assertSame('https://api.example.com/problems/out-of-stock', $problem['type']);
        self::assertSame('Out of stock', $problem['title']);
        self::assertSame(409, $problem['status']);
        self::assertSame('Product B-42 is out of stock.', $problem['detail']);
        self::assertIsString($problem['instance']);
        self::assertMatchesRegularExpression(self::UUID, $problem['instance']);
        self::assertSame('B-42', $problem['sku']);
        self::assertSame(['B-43', 'B-44'], $problem['alternatives']);
        self::assertArrayNotHasKey('class', $problem);
        self::assertStringContainsString('"type":"https://api.example.com/problems/out-of-stock"', (string) $response->getContent());
    }

    public function testInstanceProvidedByTheException(): void
    {
        self::assertSame('/orders/42', self::problem(self::request('GET', '/errors/out-of-stock-instance'))['instance']);
    }

    public function testProblemIsInherited(): void
    {
        $response = self::request('GET', '/errors/discontinued');

        self::assertSame(409, $response->getStatusCode());
        self::assertSame('https://api.example.com/problems/out-of-stock', self::problem($response)['type']);
    }

    public function testFrameworkExceptionsMappingTakesPrecedence(): void
    {
        $response = self::request('GET', '/errors/mapped');

        self::assertSame(418, $response->getStatusCode());
        self::assertSame('Mapped.', self::problem($response)['detail']);
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function hiddenDetailProvider(): iterable
    {
        yield 'unexpected exception' => ['/errors/runtime', 500, 'Internal Server Error'];
        yield 'HTTP exception' => ['/errors/not-found', 404, 'Not Found'];
        yield 'Symfony route' => ['/errors/symfony', 500, 'Internal Server Error'];
    }

    #[DataProvider('hiddenDetailProvider')]
    public function testOtherMessagesAreHiddenInProduction(string $path, int $status, string $reasonPhrase): void
    {
        $response = self::request('GET', $path, debug: false);
        $problem = self::problem($response);

        self::assertSame($status, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
        self::assertSame('about:blank', $problem['type']);
        self::assertSame($reasonPhrase, $problem['title']);
        self::assertSame($reasonPhrase, $problem['detail']);
        self::assertArrayNotHasKey('trace', $problem);
    }

    public function testDebugModeShowsTheMessage(): void
    {
        $problem = self::problem(self::request('GET', '/errors/runtime'));

        self::assertSame('Internal secret.', $problem['detail']);
        self::assertSame(\RuntimeException::class, $problem['class']);
    }

    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function routingErrorProvider(): iterable
    {
        yield 'no route' => ['GET', '/nowhere', 404];
        yield 'method not allowed' => ['DELETE', '/view/book', 405];
    }

    #[DataProvider('routingErrorProvider')]
    public function testRoutingErrorsAreProblems(string $method, string $path, int $status): void
    {
        $response = self::request($method, $path, debug: false);

        self::assertSame($status, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
        self::assertSame($status, self::problem($response)['status']);
    }

    public function testNotAcceptableIsAProblemInJson(): void
    {
        $response = self::request('GET', '/view/book', 'text/html', debug: false);
        $problem = self::problem($response);

        self::assertSame(406, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
        self::assertIsString($problem['detail']);
        self::assertStringContainsString('Supported media types', $problem['detail']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function xmlProvider(): iterable
    {
        yield 'Ostrel route' => ['/errors/out-of-stock'];
        yield 'routing error' => ['/nowhere'];
    }

    #[DataProvider('xmlProvider')]
    public function testProblemInXml(string $path): void
    {
        $response = self::request('GET', $path, 'application/xml', debug: false);

        self::assertSame('application/problem+xml', $response->headers->get('Content-Type'));
        self::assertStringContainsString('<problem xmlns="urn:ietf:rfc:7807">', (string) $response->getContent());
    }

    public function testValidationErrorsListTheViolations(): void
    {
        $response = self::request('POST', '/dto/books', content: '{"title":""}');
        $problem = self::problem($response);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('https://symfony.com/errors/validation', $problem['type']);
        self::assertIsArray($problem['violations']);
        self::assertIsArray($problem['violations'][0]);
        self::assertSame('title', $problem['violations'][0]['propertyPath']);
        self::assertArrayHasKey('instance', $problem);
    }

    public function testMalformedPayload(): void
    {
        $response = self::request('POST', '/dto/books', content: '{bad', debug: false);
        $problem = self::problem($response);

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('about:blank', $problem['type']);
        self::assertSame('Bad Request', $problem['title']);
    }

    public function testPathsRestrictTheScope(): void
    {
        // Symfony route: no format negotiated by the view layer
        $outOfScope = self::request('GET', '/errors/symfony', environment: 'api_paths', debug: false);
        self::assertStringStartsWith('text/html', (string) $outOfScope->headers->get('Content-Type'));

        $inScope = self::request('GET', '/view/book', 'text/html', 'api_paths', false);
        self::assertSame('application/problem+json', $inScope->headers->get('Content-Type'));
    }

    public function testGeneratedInstanceCanBeDisabled(): void
    {
        self::assertArrayNotHasKey('instance', self::problem(self::request('GET', '/errors/out-of-stock', environment: 'no_instance')));
        self::assertSame('/orders/42', self::problem(self::request('GET', '/errors/out-of-stock-instance', environment: 'no_instance'))['instance']);
    }

    /**
     * @return array<string, mixed>
     */
    private static function problem(Response $response): array
    {
        /** @var array<string, mixed> $problem */
        $problem = json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR);

        return $problem;
    }

    private static function request(string $method, string $path, ?string $accept = null, string $environment = 'test', bool $debug = true, ?string $content = null): Response
    {
        $kernel = self::bootKernel(['environment' => $environment, 'debug' => $debug]);
        $request = Request::create($path, $method, server: null !== $content ? ['CONTENT_TYPE' => 'application/json'] : [], content: $content);
        $request->headers->remove('Accept');
        if (null !== $accept) {
            $request->headers->set('Accept', $accept);
        }

        return $kernel->handle($request, HttpKernelInterface::MAIN_REQUEST, true);
    }
}
