<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace App\Controller;

use Ostrel\Attribute\GetList;
use Ostrel\Pagination\Page;
use Ostrel\Pagination\Pagination;
use Ostrel\Sorting\Sort;

final class NumberController
{
    /**
     * @return Page<int>
     */
    #[GetList('/numbers', name: 'numbers', sortable: ['value'], defaultSort: 'value')]
    public function __invoke(Pagination $pagination, Sort $sort): Page
    {
        $numbers = range(1, 95);
        if (\SortDirection::Descending === $sort->direction('value')) {
            $numbers = array_reverse($numbers);
        }

        return Page::fromArray($numbers, $pagination);
    }
}
