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

/**
 * A version holding a dash, kept by the configuration.
 */
#[ApiVersion('2026-01')]
final class ArchiveController
{
    /**
     * @return list<string>
     */
    #[Get('/archive', name: 'archive')]
    public function archive(): array
    {
        return [];
    }
}
