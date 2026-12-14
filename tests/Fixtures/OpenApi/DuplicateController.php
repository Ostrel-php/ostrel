<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Fixtures\OpenApi;

use Ostrel\Attribute\ApiDoc;
use Ostrel\Attribute\Get;

/**
 * Two routes differing by their host only.
 */
final class DuplicateController
{
    #[Get('/shelf', name: 'shelf_public', host: 'api.example.com')]
    public function public(): LibraryBook
    {
        return new LibraryBook('Dune', 1965, LibraryFormat::Paperback);
    }

    #[Get('/shelf', name: 'shelf_internal', host: 'internal.example.com')]
    public function internal(): LibraryBook
    {
        return new LibraryBook('Dune', 1965, LibraryFormat::Paperback);
    }

    #[Get('/hidden', name: 'hidden')]
    #[ApiDoc(hidden: true)]
    public function hidden(): LibraryBook
    {
        return new LibraryBook('Dune', 1965, LibraryFormat::Paperback);
    }
}
