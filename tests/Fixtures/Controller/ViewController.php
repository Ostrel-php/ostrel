<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Fixtures\Controller;

use Ostrel\Attribute\Delete;
use Ostrel\Attribute\Get;
use Ostrel\Attribute\Post;
use Ostrel\Tests\Fixtures\View\Book;
use Ostrel\Tests\Fixtures\View\BookProxy;
use Ostrel\Tests\Fixtures\View\BookView;
use Ostrel\Tests\Fixtures\View\ShelfView;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\Serialize;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/view')]
final class ViewController
{
    #[Get('/book')]
    public function book(): BookView
    {
        return new BookView('Dune');
    }

    #[Get('/readable')]
    public function readable(): BookView
    {
        return new BookView('Les Misérables / Fantine');
    }

    #[Post('/books', status: 201)]
    public function create(): BookView
    {
        return new BookView('Dune');
    }

    #[Delete('/books/{id}')]
    public function delete(): null
    {
        return null;
    }

    #[Get('/response')]
    public function response(): Response
    {
        return new Response('raw');
    }

    #[Get('/explicit')]
    #[Serialize(code: 202, headers: ['X-Ostrel' => 'explicit'])]
    public function explicit(): BookView
    {
        return new BookView('Dune');
    }

    #[Get('/explicit-with-status', status: 203)]
    #[Serialize(code: 202)]
    public function explicitWithStatus(): BookView
    {
        return new BookView('Dune');
    }

    #[Get('/fixed-format', format: 'xml')]
    public function fixedFormat(): BookView
    {
        return new BookView('Dune');
    }

    #[Route('/symfony', methods: ['GET'])]
    public function symfony(): BookView
    {
        return new BookView('Dune');
    }

    #[Get('/entity')]
    public function entity(): Book
    {
        return new Book();
    }

    #[Get('/proxy')]
    public function proxy(): Book
    {
        return new BookProxy();
    }

    #[Get('/nested-entity')]
    public function nestedEntity(): ShelfView
    {
        return new ShelfView(new Book());
    }
}
