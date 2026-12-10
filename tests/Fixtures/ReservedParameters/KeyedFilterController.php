<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Fixtures\ReservedParameters;

use Ostrel\Attribute\GetList;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;

/**
 * Maps the filter under a key (?filter[page]=), which cannot conflict.
 */
#[GetList('/keyed', pagination: false)]
final class KeyedFilterController
{
    /**
     * @return list<string>
     */
    public function __invoke(#[MapQueryString(key: 'filter')] ReservedFilter $filter): array
    {
        return [];
    }
}
