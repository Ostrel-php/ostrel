<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Fixtures\Handler;

use Ostrel\Attribute\MapFilter;
use Ostrel\Pagination\Page;
use Ostrel\Pagination\Pagination;
use Ostrel\Tests\Fixtures\Dto\BookFilter;
use Ostrel\Tests\Fixtures\View\BookView;

final readonly class ListBooksHandler
{
    private const array BOOKS = ['Dune' => 'Herbert', 'Children of Dune' => 'Herbert', 'God Emperor of Dune' => 'Herbert', 'Hyperion' => 'Simmons'];

    /**
     * @return Page<BookView>
     */
    public function __invoke(Pagination $pagination, #[MapFilter] ?BookFilter $filter = null): Page
    {
        $titles = array_keys(array_filter(self::BOOKS, static fn (string $author): bool => null === $filter?->author || $filter->author === $author));

        return Page::fromArray(array_map(static fn (string $title): BookView => new BookView($title), $titles), $pagination);
    }
}
