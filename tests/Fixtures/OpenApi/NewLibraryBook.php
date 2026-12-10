<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Fixtures\OpenApi;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class NewLibraryBook
{
    /**
     * @param list<string> $tags    Free keywords
     * @param string|null  $contact Who to contact about the book
     */
    public function __construct(
        /** Title of the book. */
        #[Assert\NotBlank, Assert\Length(max: 200)]
        public string $title,
        #[Assert\Range(min: 1450, max: 2100)]
        public int $year,
        public LibraryFormat $format,
        #[Assert\Choice(choices: ['novel', 'essay'])]
        public string $genre = 'novel',
        #[Assert\Email]
        public ?string $contact = null,
        #[Assert\Count(max: 5), Assert\Unique, Assert\All(constraints: [new Assert\Length(max: 20)])]
        public array $tags = [],
        #[Assert\Regex(pattern: '/^\d{13}$/')]
        public ?string $isbn = null,
        #[Assert\Positive, Assert\DivisibleBy(5)]
        public ?int $pages = null,
        #[Assert\NotNull, Assert\Valid]
        public ?LibraryPrice $price = null,
        #[Assert\DateTime]
        public ?string $receivedAt = null,
        #[Assert\Callback(callback: 'strlen')]
        public ?string $note = null,
    ) {
    }
}
