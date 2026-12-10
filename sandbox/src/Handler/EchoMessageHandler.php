<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace App\Handler;

use App\Dto\EchoMessage;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;

final readonly class EchoMessageHandler
{
    public function __invoke(#[MapRequestPayload] EchoMessage $input): EchoMessage
    {
        return $input;
    }
}
