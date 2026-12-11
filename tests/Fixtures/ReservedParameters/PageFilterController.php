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
use Ostrel\Pagination\Page;
use Ostrel\Pagination\Pagination;

/**
 * "cursor" is free on a route paginated by page number.
 */
final class PageFilterController
{
    /**
     * @return Page<string>
     */
    #[GetList('/pages')]
    public function pages(Pagination $pagination, #[MapFilter] CursorFilter $filter): Page
    {
        return new Page([], $pagination);
    }
}
