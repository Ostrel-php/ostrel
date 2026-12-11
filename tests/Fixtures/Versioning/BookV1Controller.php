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
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\DeprecatedAlias;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/books', name: 'books_')]
#[ApiVersion('1')]
final class BookV1Controller
{
    #[Get('/{id<\d+>}', name: 'show', alias: [new DeprecatedAlias('book_old', 'acme/api', '1.2')])]
    public function show(int $id): VersionedBook
    {
        return 99 === $id ? throw new NotFoundHttpException('No such book.') : new VersionedBook('Dune', '1');
    }

    /**
     * A Symfony route, versioned by its class.
     */
    #[Route('/legacy', name: 'legacy', methods: ['GET'])]
    public function legacy(): Response
    {
        return new Response('legacy');
    }
}
