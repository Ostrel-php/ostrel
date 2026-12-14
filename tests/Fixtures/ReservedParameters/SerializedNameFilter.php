<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Fixtures\ReservedParameters;

use Symfony\Component\Serializer\Attribute\SerializedName;

/**
 * Read from "?page=": reserved, whatever its PHP name.
 */
final readonly class SerializedNameFilter
{
    public function __construct(
        #[SerializedName('page')]
        public ?int $pageNumber = null,
        #[SerializedName('p')]
        public ?string $sort = null,
    ) {
    }
}
