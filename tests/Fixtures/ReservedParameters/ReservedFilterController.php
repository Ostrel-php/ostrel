<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Fixtures\ReservedParameters;

use Ostrel\Attribute\GetList;
use Ostrel\Attribute\MapFilter;

final class ReservedFilterController
{
    /**
     * @return list<string>
     */
    #[GetList('/reserved', pagination: false)]
    public function list(#[MapFilter] ReservedFilter $filter): array
    {
        return [];
    }
}
