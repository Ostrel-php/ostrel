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
use Ostrel\Pagination\CursorPage;
use Ostrel\Pagination\CursorPagination;

final class CursorFilterController
{
    /**
     * @return CursorPage<string>
     */
    #[GetList('/cursors', pagination: 'cursor')]
    public function cursors(CursorPagination $pagination, #[MapFilter] CursorFilter $filter): CursorPage
    {
        return new CursorPage([], $pagination);
    }
}
