<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Fixtures\Doctrine;

use Ostrel\Bridge\Doctrine\FilterBy;
use Ostrel\Bridge\Doctrine\FilterOperator;

final readonly class NovelFilter
{
    /**
     * @param list<int>        $id
     * @param list<NovelGenre> $genres
     */
    public function __construct(
        public ?string $title = null,
        #[FilterBy(FilterOperator::Contains, field: 'title')]
        public ?string $contains = null,
        #[FilterBy(FilterOperator::StartsWith, field: 'title')]
        public ?string $startsWith = null,
        public array $id = [],
        public ?NovelGenre $genre = null,
        #[FilterBy(field: 'genre')]
        public array $genres = [],
        public ?YearRange $year = null,
        #[FilterBy(field: 'year')]
        public ?int $exactYear = null,
        // The identifier of the association
        public ?int $author = null,
        #[FilterBy(field: 'a.name')]
        public ?string $authorName = null,
        #[FilterBy(FilterOperator::GreaterThan)]
        public ?\DateTimeImmutable $addedAt = null,
        #[FilterBy(apply: false)]
        public ?string $search = null,
    ) {
    }
}
