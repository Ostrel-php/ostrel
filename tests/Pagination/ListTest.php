<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Pagination;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class ListTest extends KernelTestCase
{
    public function testFirstPage(): void
    {
        $response = self::request('/lists/books');
        $body = self::json($response);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(self::titles(1, 10), array_column(self::items($body), 'title'));
        self::assertSame(['page' => 1, 'itemsPerPage' => 10, 'totalItems' => 25, 'totalPages' => 3], $body['pagination']);
        self::assertSame([
            'self' => '/lists/books?page=1',
            'first' => '/lists/books?page=1',
            'next' => '/lists/books?page=2',
            'last' => '/lists/books?page=3',
        ], $body['links']);
        self::assertSame('</lists/books?page=1>; rel="first", </lists/books?page=2>; rel="next", </lists/books?page=3>; rel="last"', $response->headers->get('Link'));
    }

    public function testLastPage(): void
    {
        $body = self::json(self::request('/lists/books?page=3'));

        self::assertSame(self::titles(21, 25), array_column(self::items($body), 'title'));
        self::assertIsArray($body['links']);
        self::assertSame('/lists/books?page=2', $body['links']['prev']);
        self::assertArrayNotHasKey('next', $body['links']);
    }

    public function testPageAfterTheLastOneIsEmpty(): void
    {
        $response = self::request('/lists/books?page=9');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([], self::json($response)['items']);
    }

    public function testClientPageSizeAndOtherParametersAreKeptInLinks(): void
    {
        $body = self::json(self::request('/lists/books?q=dune&itemsPerPage=5&page=2'));

        self::assertSame(self::titles(6, 10), array_column(self::items($body), 'title'));
        self::assertIsArray($body['links']);
        self::assertSame('/lists/books?q=dune&itemsPerPage=5&page=3', $body['links']['next']);
    }

    public function testPageSizeIsClampedToTheMaximum(): void
    {
        $body = self::json(self::request('/lists/books?itemsPerPage=1000', environment: 'small_pages'));

        self::assertIsArray($body['pagination']);
        self::assertSame(20, $body['pagination']['itemsPerPage']);
        self::assertIsArray($body['links']);
        self::assertSame('/lists/books?itemsPerPage=20&page=2', $body['links']['next']);
    }

    public function testRouteDefaultPageSizeIsClampedToo(): void
    {
        $body = self::json(self::request('/lists/books', environment: 'small_pages'));

        self::assertIsArray($body['pagination']);
        self::assertSame(10, $body['pagination']['itemsPerPage']);
    }

    public function testMaximumCanBeRemoved(): void
    {
        $body = self::json(self::request('/lists/books?itemsPerPage=1000', environment: 'unlimited_pages'));

        self::assertIsArray($body['pagination']);
        self::assertSame(1000, $body['pagination']['itemsPerPage']);
        self::assertCount(25, self::items($body));
    }

    public function testParametersCanBeRenamed(): void
    {
        $body = self::json(self::request('/lists/books?p=2&size=4', environment: 'renamed_parameters'));

        self::assertSame(self::titles(5, 8), array_column(self::items($body), 'title'));
        self::assertIsArray($body['links']);
        self::assertSame('/lists/books?p=3&size=4', $body['links']['next']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidParameterProvider(): iterable
    {
        yield 'page 0' => ['page=0'];
        yield 'page not a number' => ['page=abc'];
        yield 'negative page size' => ['itemsPerPage=-1'];
        yield 'page as an array' => ['page[]=1'];
    }

    #[DataProvider('invalidParameterProvider')]
    public function testInvalidParameterIsABadRequest(string $query): void
    {
        $response = self::request('/lists/books?'.$query, catch: true);
        $problem = self::json($response);

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
        self::assertIsString($problem['detail']);
        self::assertStringContainsString('must be a positive integer', $problem['detail']);
    }

    public function testPageWhoseOffsetOverflowsIsABadRequest(): void
    {
        $response = self::request('/lists/books?page=9223372036854775807', catch: true);

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('The query parameter "page" is too large.', self::json($response)['detail']);
    }

    public function testPartialPaginationHasNoTotal(): void
    {
        $first = self::json(self::request('/lists/partial'));
        self::assertSame(['page' => 1, 'itemsPerPage' => 2], $first['pagination']);
        self::assertIsArray($first['links']);
        self::assertSame('/lists/partial?page=2', $first['links']['next']);
        self::assertArrayNotHasKey('last', $first['links']);

        $third = self::json(self::request('/lists/partial?page=3'));
        self::assertIsArray($third['links']);
        self::assertArrayNotHasKey('next', $third['links']);
    }

    public function testListWithoutPaginationOnlyHasItems(): void
    {
        self::assertSame('{"items":[{"title":"Dune"},{"title":"Hyperion"}]}', self::request('/lists/plain')->getContent());
    }

    public function testPaginatedListMustReturnAPage(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('must return a "Ostrel\Pagination\Page"');

        self::request('/lists/not-a-page');
    }

    public function testPaginationIsOnlyAvailableOnPaginatedLists(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('is only available on #[GetList] routes paginated by page number');

        self::request('/lists/pagination-outside-list');
    }

    public function testCollectionInXml(): void
    {
        $content = (string) self::request('/lists/plain', 'application/xml')->getContent();

        self::assertStringContainsString('<collection><items><item><title>Dune</title></item><item><title>Hyperion</title></item></items></collection>', $content);
    }

    public function testMapAppliesToEachItem(): void
    {
        self::assertSame([['title' => 'Dune'], ['title' => 'Dune']], self::json(self::request('/lists/mapped'))['items']);
    }

    public function testEntityGuardAppliesToItems(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('cannot be serialized by an Ostrel route');

        self::request('/lists/entities');
    }

    public function testListDeclaredOnAFilterDto(): void
    {
        $body = self::json(self::request('/dto/books?author=Herbert&page=2'));

        self::assertSame([['title' => 'God Emperor of Dune']], $body['items']);
        self::assertSame(['page' => 2, 'itemsPerPage' => 2, 'totalItems' => 3, 'totalPages' => 2], $body['pagination']);
    }

    public function testInvalidFilterIsABadRequest(): void
    {
        $response = self::request('/dto/books?author[]=Herbert', catch: true);

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
        self::assertSame(400, self::json($response)['status']);
    }

    public function testDefaultPageSizeCannotExceedTheMaximum(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        self::bootKernel(['environment' => 'invalid_pagination']);
    }

    /**
     * @return list<string>
     */
    private static function titles(int $from, int $to): array
    {
        return array_map(static fn (int $i): string => 'Book '.$i, range($from, $to));
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return list<array<string, mixed>>
     */
    private static function items(array $body): array
    {
        /** @var list<array<string, mixed>> $items */
        $items = $body['items'];

        return $items;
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
