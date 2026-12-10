<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Fixtures\Dto;

use Ostrel\Attribute\Patch;
use Ostrel\Tests\Fixtures\Handler\UpdateBookHandler;
use Symfony\Component\Validator\Constraints as Assert;

#[Patch('/dto/books/{id}', requirements: ['id' => '\d+'], handler: UpdateBookHandler::class)]
final class UpdateBook
{
    #[Assert\NotBlank(allowNull: true)]
    public string $title;

    #[Assert\Length(max: 20)]
    public ?string $subtitle;
}
