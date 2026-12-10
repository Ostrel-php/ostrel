<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Fixtures\ReservedParameters;

/**
 * Declares "page", reserved for pagination.
 */
final readonly class ReservedFilter
{
    public function __construct(
        public ?string $author = null,
        public ?int $page = null,
    ) {
    }
}
