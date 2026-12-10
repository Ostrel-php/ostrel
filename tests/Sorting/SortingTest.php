<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Sorting;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class SortingTest extends KernelTestCase
{
    public function testDefaultSortWithoutParameter(): void
    {
        self::assertSame(['year Descending'], self::json(self::request('/lists/sorted'))['items']);
    }

    public function testEmptyParameterGivesTheDefaultSort(): void
    {
        self::assertSame(['year Descending'], self::json(self::request('/lists/sorted?sort='))['items']);
    }

    public function testRequestedSort(): void
    {
        self::assertSame(['title Ascending', 'year Descending'], self::json(self::request('/lists/sorted?sort=title,-year'))['items']);
    }

    public function testSortWithoutPagination(): void
    {
        self::assertSame(['title Descending'], self::json(self::request('/lists/sorted-plain?sort=-title'))['items']);
    }

    public function testLinksKeepTheSort(): void
    {
        $body = self::json(self::request('/lists/sorted?sort=title,-year&itemsPerPage=1'));

        self::assertIsArray($body['links']);
        self::assertSame('/lists/sorted?sort=title%2C-year&itemsPerPage=1&page=2', $body['links']['next']);
    }

    public function testParameterCanBeRenamed(): void
    {
        self::assertSame(['title Ascending'], self::json(self::request('/lists/sorted?order=title', environment: 'renamed_parameters'))['items']);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function badRequestProvider(): iterable
    {
        yield 'unknown field' => ['/lists/sorted?sort=author', 'The field "author" is not sortable. Sortable fields: "title", "year".'];
        yield 'repeated field' => ['/lists/sorted?sort=title,-title', 'more than once'];
        yield 'malformed' => ['/lists/sorted?sort=title,', 'malformed'];
        yield 'not a string' => ['/lists/sorted?sort[]=title', 'must be a string'];
        yield 'route without sortable fields' => ['/lists/books?sort=title', 'does not support sorting'];
    }

    #[DataProvider('badRequestProvider')]
    public function testInvalidSortIsABadRequest(string $uri, string $detail): void
    {
        $response = self::request($uri, catch: true);
        $problem = self::json($response);

        self::assertSame(400, $response->getStatusCode());
        self::assertIsString($problem['detail']);
        self::assertStringContainsString($detail, $problem['detail']);
    }

    public function testSortIsOnlyAvailableOnRoutesWithSortableFields(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('only available on #[GetList] routes declaring sortable fields');

        self::request('/lists/sort-without-sortable');
    }

    public function testReservedParametersMustHaveDifferentNames(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('must have different names');

        self::bootKernel(['environment' => 'clashing_parameters']);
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

    private static function request(string $uri, string $environment = 'test', bool $catch = false): Response
    {
        $kernel = self::bootKernel(['environment' => $environment, 'debug' => false]);
        $request = Request::create($uri);
        $request->headers->remove('Accept');

        return $kernel->handle($request, HttpKernelInterface::MAIN_REQUEST, $catch);
    }
}
