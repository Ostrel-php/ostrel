<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Fixtures\Dto;

use Ostrel\Attribute\GetList;
use Ostrel\Tests\Fixtures\Handler\ListBooksHandler;

#[GetList('/dto/books', name: 'dto_book_list', handler: ListBooksHandler::class, itemsPerPage: 2)]
final readonly class BookFilter
{
    public function __construct(
        public ?string $author = null,
    ) {
    }
}
