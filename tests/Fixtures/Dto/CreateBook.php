<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Fixtures\Dto;

use Ostrel\Attribute\Post;
use Ostrel\Attribute\Put;
use Ostrel\Tests\Fixtures\Handler\CreateBookHandler;
use Ostrel\Tests\Fixtures\Handler\ReplaceBookHandler;
use Symfony\Component\Validator\Constraints as Assert;

#[Post('/dto/books', name: 'dto_book_create', handler: CreateBookHandler::class, status: 201)]
#[Put('/dto/books/{id}', requirements: ['id' => '\d+'], handler: ReplaceBookHandler::class)]
final readonly class CreateBook
{
    public function __construct(
        #[Assert\NotBlank]
        public string $title,
    ) {
    }
}
