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
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

final class UnknownStatusController
{
    /**
     * The status of UnauthorizedHttpException is given to its constructor.
     */
    #[Get('/secret', name: 'secret')]
    #[ApiDoc(problems: [UnauthorizedHttpException::class])]
    public function secret(): LibraryBook
    {
        return new LibraryBook('Dune', 1965, LibraryFormat::Paperback);
    }
}
