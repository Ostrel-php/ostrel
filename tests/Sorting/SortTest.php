<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Sorting;

use Ostrel\Sorting\Sort;
use Ostrel\Sorting\SortField;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SortTest extends TestCase
{
    private const array SORTABLE = ['title', 'publishedAt', 'price'];

    public function testFieldsKeepTheirOrderAndDirection(): void
    {
        $sort = Sort::fromString('-publishedAt,title', self::SORTABLE);

        self::assertEquals([new SortField('publishedAt', \SortDirection::Descending), new SortField('title', \SortDirection::Ascending)], $sort->fields);
        self::assertSame(\SortDirection::Descending, $sort->direction('publishedAt'));
        self::assertNull($sort->direction('price'));
        self::assertCount(2, $sort);
        self::assertFalse($sort->isEmpty());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidProvider(): iterable
    {
        yield 'unknown field' => ['author', 'is not sortable'];
        yield 'repeated field' => ['title,-title', 'more than once'];
        yield 'empty item' => ['title,,price', 'malformed'];
        yield 'lone minus' => ['-', 'malformed'];
        yield 'trailing comma' => ['title,', 'malformed'];
        yield 'space is not trimmed' => ['title, price', 'is not sortable'];
    }

    #[DataProvider('invalidProvider')]
    public function testInvalidValueIsRejected(string $value, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        Sort::fromString($value, self::SORTABLE);
    }

    public function testEmptySort(): void
    {
        self::assertTrue((new Sort())->isEmpty());
    }
}
