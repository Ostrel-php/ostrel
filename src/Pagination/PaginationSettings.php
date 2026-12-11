<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Pagination;

/**
 * Application-wide pagination settings, from "ostrel.pagination" (ADR 0011).
 *
 * @internal
 */
final readonly class PaginationSettings
{
    /**
     * @param int|false $maxItemsPerPage Largest page size a client may ask for, false for no limit
     */
    public function __construct(
        public int $itemsPerPage = 30,
        public int|false $maxItemsPerPage = 500,
        public string $pageParameter = 'page',
        public string $itemsPerPageParameter = 'itemsPerPage',
        public string $cursorParameter = 'cursor',
    ) {
    }
}
