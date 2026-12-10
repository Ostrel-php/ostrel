<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Fixtures\Controller;

use Ostrel\Attribute\Get;
use Ostrel\Attribute\GetList;
use Ostrel\Pagination\Page;
use Ostrel\Pagination\Pagination;
use Ostrel\Sorting\Sort;
use Ostrel\Sorting\SortField;
use Ostrel\Tests\Fixtures\View\Book;
use Ostrel\Tests\Fixtures\View\BookOutput;
use Ostrel\Tests\Fixtures\View\BookView;
use Symfony\Component\HttpKernel\Attribute\Serialize;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/lists')]
final class ListController
{
    /**
     * 25 books, 10 per page by default.
     *
     * @return Page<BookView>
     */
    #[GetList('/books', itemsPerPage: 10)]
    public function books(Pagination $pagination): Page
    {
        return Page::fromArray(array_map(static fn (int $i): BookView => new BookView('Book '.$i), range(1, 25)), $pagination);
    }

    /**
     * Partial pagination: two full pages, then a short one, without count.
     *
     * @return Page<BookView>
     */
    #[GetList('/partial', itemsPerPage: 2)]
    public function partial(Pagination $pagination): Page
    {
        $count = $pagination->page < 3 ? $pagination->itemsPerPage : 1;

        return new Page(array_fill(0, $count, new BookView('Dune')), $pagination);
    }

    /**
     * @return list<BookView>
     */
    #[GetList('/plain', pagination: false)]
    public function plain(): array
    {
        return [new BookView('Dune'), new BookView('Hyperion')];
    }

    /**
     * @return list<BookView>
     */
    #[GetList('/not-a-page')]
    public function notAPage(): array
    {
        return [new BookView('Dune')];
    }

    #[Get('/pagination-outside-list')]
    public function paginationOutsideList(Pagination $pagination): BookView
    {
        return new BookView('Dune');
    }

    /**
     * @return Page<Book>
     */
    #[GetList('/mapped')]
    #[Serialize(map: BookOutput::class)]
    public function mapped(Pagination $pagination): Page
    {
        return Page::fromArray([new Book(), new Book()], $pagination);
    }

    /**
     * @return Page<Book>
     */
    #[GetList('/entities')]
    public function entities(Pagination $pagination): Page
    {
        return Page::fromArray([new Book()], $pagination);
    }

    /**
     * Echoes the resolved sort order as items.
     *
     * @return Page<string>
     */
    #[GetList('/sorted', sortable: ['title', 'year'], defaultSort: '-year')]
    public function sorted(Pagination $pagination, Sort $sort): Page
    {
        return Page::fromArray(self::describe($sort), $pagination);
    }

    /**
     * @return list<string>
     */
    #[GetList('/sorted-plain', pagination: false, sortable: ['title'])]
    public function sortedPlain(Sort $sort): array
    {
        return self::describe($sort);
    }

    /**
     * @return list<string>
     */
    #[GetList('/sort-without-sortable', pagination: false)]
    public function sortWithoutSortable(Sort $sort): array
    {
        return self::describe($sort);
    }

    /**
     * @return list<string>
     */
    private static function describe(Sort $sort): array
    {
        return array_map(static fn (SortField $field): string => $field->field.' '.$field->direction->name, $sort->fields);
    }
}
