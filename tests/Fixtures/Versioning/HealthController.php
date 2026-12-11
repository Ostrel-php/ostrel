<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Fixtures\Versioning;

use Ostrel\Attribute\Get;

/**
 * Without version: part of every version.
 */
final class HealthController
{
    /**
     * @return array<string, string>
     */
    #[Get('/health', name: 'health')]
    public function health(): array
    {
        return ['status' => 'ok'];
    }
}
