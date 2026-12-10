<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Pagination;

use Ostrel\Pagination\Page;
use Ostrel\Pagination\Pagination;
use PHPUnit\Framework\TestCase;

final class PageTest extends TestCase
{
    public function testPaginationGivesOffsetAndLimit(): void
    {
        $pagination = new Pagination(3, 20);

        self::assertSame(40, $pagination->offset());
        self::assertSame(20, $pagination->limit());
    }

    public function testPaginationRejectsNonPositiveValues(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Pagination(0, 10);
    }

    public function testFromArraySlicesTheList(): void
    {
        $page = Page::fromArray(['a' => 1, 'b' => 2, 'c' => 3, 'd' => 4, 'e' => 5], new Pagination(2, 2));

        self::assertSame([3, 4], $page->items);
        self::assertSame(5, $page->totalItems);
        self::assertSame(3, $page->totalPages());
        self::assertTrue($page->hasPrevious());
        self::assertTrue($page->hasNext());
        self::assertCount(2, $page);
    }

    public function testEmptyCollectionHasOnePage(): void
    {
        $page = new Page([], new Pagination(), 0);

        self::assertSame(1, $page->totalPages());
        self::assertFalse($page->hasNext());
    }

    public function testPartialPageAssumesANextPageWhenFull(): void
    {
        self::assertTrue((new Page([1, 2], new Pagination(1, 2)))->hasNext());
        self::assertFalse((new Page([1], new Pagination(1, 2)))->hasNext());
        self::assertNull((new Page([1], new Pagination(1, 2)))->totalPages());
    }

    public function testItemsCanBeReplaced(): void
    {
        $page = new Page((static function () {
            yield 1;
            yield 2;
        })(), new Pagination(1, 2), 10);
        $strings = $page->withItems(['one', 'two']);

        self::assertSame(['one', 'two'], iterator_to_array($strings));
        self::assertSame(10, $strings->totalItems);
        self::assertSame([1, 2], $page->items);
    }

    public function testNegativeTotalIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Page([], new Pagination(), -1);
    }
}
