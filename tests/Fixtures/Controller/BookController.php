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
use Ostrel\Attribute\Patch;
use Ostrel\Attribute\Post;
use Ostrel\Attribute\Put;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/books', name: 'book_')]
final class BookController
{
    #[Get('', name: 'list')]
    public function list(): Response
    {
        return new Response();
    }

    #[Get('/{id}', name: 'show', requirements: ['id' => '\d+'])]
    public function show(): Response
    {
        return new Response();
    }

    #[Post('', name: 'create')]
    public function create(): Response
    {
        return new Response();
    }

    #[Put('/{id}', name: 'replace')]
    public function replace(): Response
    {
        return new Response();
    }

    #[Patch('/{id}', name: 'update')]
    public function update(): Response
    {
        return new Response();
    }

    #[Delete('/{id}', name: 'delete')]
    public function delete(): Response
    {
        return new Response();
    }

    #[Route('/{id}/cover', name: 'cover', methods: ['GET', 'HEAD'])]
    public function cover(): Response
    {
        return new Response();
    }

    #[Get('/search', name: 'search')]
    #[Post('/search', name: 'search_post')]
    public function search(): Response
    {
        return new Response();
    }

    #[Get('/featured')]
    public function featured(): Response
    {
        return new Response();
    }
}
