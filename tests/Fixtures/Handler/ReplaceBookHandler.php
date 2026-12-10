<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Fixtures\Handler;

use Ostrel\Tests\Fixtures\Dto\CreateBook;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;

final readonly class ReplaceBookHandler
{
    public function __invoke(int $id, #[MapRequestPayload] CreateBook $input): Response
    {
        return new Response($id.' '.$input->title);
    }
}
