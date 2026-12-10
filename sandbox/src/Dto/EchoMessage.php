<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace App\Dto;

use App\Handler\EchoMessageHandler;
use Ostrel\Attribute\Post;
use Symfony\Component\Validator\Constraints as Assert;

#[Post('/echo', name: 'echo', handler: EchoMessageHandler::class)]
final readonly class EchoMessage
{
    public function __construct(
        #[Assert\NotBlank]
        public string $message,
    ) {
    }
}
