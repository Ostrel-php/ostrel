<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Fixtures\OpenApi;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class LibraryFilter
{
    /**
     * @param list<string> $tags
     */
    public function __construct(
        /** Name of the author. */
        public ?string $author = null,
        public array $tags = [],
        public ?LibraryPriceRange $price = null,
        #[Assert\Choice(choices: ['new', 'used'])]
        public ?string $condition = null,
    ) {
    }
}
