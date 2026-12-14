<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\View;

use Ostrel\Tests\Fixtures\View\Book;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ControllerDoesNotReturnResponseException;
use Symfony\Component\HttpKernel\Exception\NotAcceptableHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Serializer\SerializerInterface;

final class ViewTest extends KernelTestCase
{
    public function testReturnedObjectIsSerialized(): void
    {
        $response = self::request('GET', '/view/book');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/json', $response->headers->get('Content-Type'));
        self::assertSame('{"title":"Dune"}', $response->getContent());
        self::assertSame(['Accept'], $response->getVary());
    }

    public function testJsonKeepsSlashesAndUnicodeReadable(): void
    {
        self::assertSame('{"title":"Les Misérables / Fantine"}', self::request('GET', '/view/readable')->getContent());
    }

    public function testStatusArgumentSetsTheStatusCode(): void
    {
        self::assertSame(201, self::request('POST', '/view/books')->getStatusCode());
    }

    public function testNullResultGivesNoContent(): void
    {
        $response = self::request('DELETE', '/view/books/1');

        self::assertSame(204, $response->getStatusCode());
        self::assertSame('', $response->getContent());
    }

    public function testReturnedResponseIsUnchanged(): void
    {
        $response = self::request('GET', '/view/response');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('raw', $response->getContent());
    }

    public function testExplicitSerializeAttributeIsHonored(): void
    {
        $response = self::request('GET', '/view/explicit');

        self::assertSame(202, $response->getStatusCode());
        self::assertSame('explicit', $response->headers->get('X-Ostrel'));
        self::assertSame('{"title":"Dune"}', $response->getContent());
    }

    public function testRouteStatusTakesPrecedenceOverExplicitCode(): void
    {
        self::assertSame(203, self::request('GET', '/view/explicit-with-status')->getStatusCode());
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function acceptProvider(): iterable
    {
        yield 'JSON' => ['application/json', 'application/json', '{"title":"Dune"}'];
        yield 'XML' => ['application/xml', 'application/xml', '<title>Dune</title>'];
        yield 'XML as text' => ['text/xml', 'text/xml; charset=UTF-8', '<title>Dune</title>'];
        yield 'browser' => ['text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8', 'application/xml', '<title>Dune</title>'];
        yield 'JSON excluded' => ['application/json;q=0, */*', 'application/xml', '<title>Dune</title>'];
        yield 'same quality, configuration order' => ['application/xml, application/json', 'application/json', '{"title":"Dune"}'];
        yield 'quality values' => ['application/json;q=0.5, application/xml', 'application/xml', '<title>Dune</title>'];
        yield 'any media type' => ['*/*', 'application/json', '{"title":"Dune"}'];
        yield 'any application media type' => ['application/*', 'application/json', '{"title":"Dune"}'];
        yield 'unsupported then supported' => ['text/html, application/xml;q=0.9', 'application/xml', '<title>Dune</title>'];
    }

    #[DataProvider('acceptProvider')]
    public function testFormatIsNegotiatedFromTheAcceptHeader(string $accept, string $contentType, string $body): void
    {
        $response = self::request('GET', '/view/book', $accept);

        self::assertSame($contentType, $response->headers->get('Content-Type'));
        self::assertStringContainsString($body, (string) $response->getContent());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unacceptableProvider(): iterable
    {
        yield 'unsupported media type' => ['text/html'];
        yield 'zero quality' => ['application/json;q=0'];
        yield 'JSON-LD, not supported' => ['application/ld+json'];
    }

    #[DataProvider('unacceptableProvider')]
    public function testUnacceptableRequestIsRejected(string $accept): void
    {
        $this->expectException(NotAcceptableHttpException::class);

        self::request('GET', '/view/book', $accept);
    }

    /**
     * Nothing to serialize: any Accept header is fine, such as for a CSV export.
     */
    public function testRouteReturningNoValueIsNotNegotiated(): void
    {
        self::assertSame('raw', self::request('GET', '/view/response', 'text/csv')->getContent());
        self::assertSame(204, self::request('DELETE', '/view/books/1', 'text/html')->getStatusCode());
    }

    public function testFormatFixedByTheRouteIsNotNegotiated(): void
    {
        $response = self::request('GET', '/view/fixed-format', 'application/json');

        self::assertStringContainsString('<title>Dune</title>', (string) $response->getContent());
        self::assertSame([], $response->getVary());
    }

    public function testSymfonyRouteIsNotSerialized(): void
    {
        $this->expectException(ControllerDoesNotReturnResponseException::class);

        self::request('GET', '/view/symfony');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function entityProvider(): iterable
    {
        yield 'entity' => ['/view/entity'];
        yield 'Doctrine proxy' => ['/view/proxy'];
        yield 'entity nested in a DTO' => ['/view/nested-entity'];
    }

    #[DataProvider('entityProvider')]
    public function testEntityIsNeverSerialized(string $path): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('cannot be serialized by an Ostrel route');

        self::request('GET', $path);
    }

    public function testEntityGuardDoesNotAffectOtherSerializerUses(): void
    {
        self::bootKernel();
        $serializer = self::getContainer()->get('serializer');
        self::assertInstanceOf(SerializerInterface::class, $serializer);

        self::assertSame('{"title":"Dune"}', $serializer->serialize(new Book(), 'json'));
    }

    public function testEnabledFormatsAreConfigurable(): void
    {
        $this->expectException(NotAcceptableHttpException::class);

        self::request('GET', '/view/book', 'application/xml', 'json_only');
    }

    public function testUnsupportedFormatIsRejectedInConfiguration(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        self::bootKernel(['environment' => 'invalid_format']);
    }

    private static function request(string $method, string $path, ?string $accept = null, string $environment = 'test'): Response
    {
        $kernel = self::bootKernel(['environment' => $environment]);
        $request = Request::create($path, $method);
        // Request::create() sends a browser-like Accept header by default
        $request->headers->remove('Accept');
        if (null !== $accept) {
            $request->headers->set('Accept', $accept);
        }

        return $kernel->handle($request, HttpKernelInterface::MAIN_REQUEST, false);
    }
}
