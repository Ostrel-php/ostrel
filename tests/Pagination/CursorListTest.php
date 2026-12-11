<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Pagination;

use Ostrel\Attribute\GetList;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class CursorListTest extends KernelTestCase
{
    public function testFirstPage(): void
    {
        $response = self::request('/lists/cursor');
        $body = self::json($response);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['Book 1', 'Book 2'], self::titles($body));
        self::assertSame(['itemsPerPage' => 2], $body['pagination']);
        self::assertSame(['self' => '/lists/cursor', 'first' => '/lists/cursor', 'next' => '/lists/cursor?cursor=2'], $body['links']);
        self::assertSame('</lists/cursor>; rel="first", </lists/cursor?cursor=2>; rel="next"', $response->headers->get('Link'));
    }

    public function testMiddlePage(): void
    {
        $body = self::json(self::request('/lists/cursor?cursor=2'));

        self::assertSame(['Book 3', 'Book 4'], self::titles($body));
        self::assertSame([
            'self' => '/lists/cursor?cursor=2',
            'first' => '/lists/cursor',
            'prev' => '/lists/cursor?cursor=0',
            'next' => '/lists/cursor?cursor=4',
        ], $body['links']);
    }

    public function testLastPageHasNoNextLink(): void
    {
        $body = self::json(self::request('/lists/cursor?cursor=4'));

        self::assertSame(['Book 5'], self::titles($body));
        self::assertIsArray($body['links']);
        self::assertArrayNotHasKey('next', $body['links']);
        self::assertArrayNotHasKey('last', $body['links']);
    }

    public function testClientPageSizeAndOtherParametersAreKeptInLinks(): void
    {
        $body = self::json(self::request('/lists/cursor?q=dune&itemsPerPage=3&cursor=1'));

        self::assertSame(['Book 2', 'Book 3', 'Book 4'], self::titles($body));
        self::assertSame([
            'self' => '/lists/cursor?q=dune&itemsPerPage=3&cursor=1',
            'first' => '/lists/cursor?q=dune&itemsPerPage=3',
            'prev' => '/lists/cursor?q=dune&itemsPerPage=3&cursor=0',
            'next' => '/lists/cursor?q=dune&itemsPerPage=3&cursor=4',
        ], $body['links']);
    }

    public function testPageSizeIsClampedToTheMaximum(): void
    {
        $body = self::json(self::request('/lists/cursor?itemsPerPage=1000', environment: 'small_pages'));

        self::assertSame(['itemsPerPage' => 20], $body['pagination']);
    }

    public function testParameterCanBeRenamed(): void
    {
        $body = self::json(self::request('/lists/cursor?after=2&size=1', environment: 'renamed_parameters'));

        self::assertSame(['Book 3'], self::titles($body));
        self::assertIsArray($body['links']);
        self::assertSame('/lists/cursor?after=3&size=1', $body['links']['next']);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidParameterProvider(): iterable
    {
        yield 'empty cursor' => ['cursor=', 'The query parameter "cursor" must be a non-empty string.'];
        yield 'cursor as an array' => ['cursor[]=1', 'The query parameter "cursor" must be a non-empty string.'];
        yield 'negative page size' => ['itemsPerPage=-1', 'The query parameter "itemsPerPage" must be a positive integer.'];
    }

    #[DataProvider('invalidParameterProvider')]
    public function testInvalidParameterIsABadRequest(string $query, string $detail): void
    {
        $response = self::request('/lists/cursor?'.$query, catch: true);

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
        self::assertSame($detail, self::json($response)['detail']);
    }

    public function testCollectionInXml(): void
    {
        $content = (string) self::request('/lists/cursor', 'application/xml')->getContent();

        self::assertStringContainsString('<collection><items><item><title>Book 1</title></item><item><title>Book 2</title></item></items><pagination><itemsPerPage>2</itemsPerPage></pagination>', $content);
    }

    public function testCursorListMustReturnACursorPage(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('paginated by cursor, must return a "Ostrel\Pagination\CursorPage", "array" given');

        self::request('/lists/cursor-returning-a-list');
    }

    public function testPageNumbersAreNotAvailableOnCursorLists(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('is only available on #[GetList] routes paginated by page number');

        self::request('/lists/cursor-not-a-cursor-page');
    }

    public function testCursorIsNotAvailableOnPageLists(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('is only available on #[GetList] routes paginated by cursor');

        self::request('/lists/page-asking-a-cursor');
    }

    public function testOtherStringsAreRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The pagination of a #[GetList] route must be true, false or "cursor", "cursors" given.');

        new GetList('/books', pagination: 'cursors'); // @phpstan-ignore argument.type
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return list<mixed>
     */
    private static function titles(array $body): array
    {
        /** @var list<array<string, mixed>> $items */
        $items = $body['items'];

        return array_column($items, 'title');
    }

    /**
     * @return array<string, mixed>
     */
    private static function json(Response $response): array
    {
        /** @var array<string, mixed> $body */
        $body = json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR);

        return $body;
    }

    private static function request(string $uri, ?string $accept = null, string $environment = 'test', bool $catch = false): Response
    {
        $kernel = self::bootKernel(['environment' => $environment, 'debug' => false]);
        $request = Request::create($uri);
        $request->headers->remove('Accept');
        if (null !== $accept) {
            $request->headers->set('Accept', $accept);
        }

        return $kernel->handle($request, HttpKernelInterface::MAIN_REQUEST, $catch);
    }
}
