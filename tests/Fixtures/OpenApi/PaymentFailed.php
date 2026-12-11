<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Fixtures\OpenApi;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * An HTTP exception built with arguments: its status cannot be known without building it.
 */
final class PaymentFailed extends HttpException
{
    public function __construct(string $reason)
    {
        parent::__construct(402, $reason);
    }
}
