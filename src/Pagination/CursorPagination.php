<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Pagination;

/**
 * Position requested by the client on a cursor #[GetList] route, resolved from the query string (ADR 0022).
 */
final readonly class CursorPagination
{
    /**
     * @param string|null $cursor Opaque position given by the client, null for the first page
     */
    public function __construct(
        public ?string $cursor = null,
        public int $itemsPerPage = 30,
    ) {
        if ($itemsPerPage < 1) {
            throw new \InvalidArgumentException(\sprintf('The page size must be a positive integer, %d given.', $itemsPerPage));
        }
        if ('' === $cursor) {
            throw new \InvalidArgumentException('The cursor cannot be empty: use null for the first page.');
        }
    }
}
