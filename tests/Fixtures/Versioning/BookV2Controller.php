<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Fixtures\Versioning;

use Ostrel\Attribute\ApiVersion;
use Ostrel\Attribute\Get;

#[ApiVersion('2')]
final class BookV2Controller
{
    #[Get('/books/{id<\d+>}', name: 'books_v2_show')]
    public function show(int $id): VersionedBook
    {
        return new VersionedBook('Dune', '2');
    }

    /**
     * Unchanged between the versions: the method takes precedence over the class.
     *
     * @return list<string>
     */
    #[Get('/authors', name: 'authors')]
    #[ApiVersion('1', '2')]
    public function authors(): array
    {
        return ['Frank Herbert'];
    }
}
