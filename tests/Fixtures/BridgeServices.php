<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Fixtures;

use Ostrel\Bridge\Doctrine\QueryFilter;
use Ostrel\Bridge\Doctrine\QueryPaginator;

/**
 * The services of the Doctrine bridge, autowired as in an application.
 */
final readonly class BridgeServices
{
    public function __construct(
        public QueryPaginator $queryPaginator,
        public QueryFilter $queryFilter,
    ) {
    }
}
