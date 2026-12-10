<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Pagination;

/**
 * Page requested by the client, resolved from the query string (ADR 0011).
 */
final readonly class Pagination
{
    public function __construct(
        public int $page = 1,
        public int $itemsPerPage = 30,
    ) {
        if ($page < 1 || $itemsPerPage < 1) {
            throw new \InvalidArgumentException(\sprintf('The page and the page size must be positive integers, %d and %d given.', $page, $itemsPerPage));
        }
        if ($page > intdiv(\PHP_INT_MAX, $itemsPerPage)) {
            throw new \InvalidArgumentException(\sprintf('The page %d is too large.', $page));
        }
    }

    /**
     * Number of items before the page.
     *
     * @return int<0, max>
     */
    public function offset(): int
    {
        return max(0, ($this->page - 1) * $this->itemsPerPage);
    }

    /**
     * Number of items of the page.
     *
     * @return int<1, max>
     */
    public function limit(): int
    {
        return max(1, $this->itemsPerPage);
    }
}
