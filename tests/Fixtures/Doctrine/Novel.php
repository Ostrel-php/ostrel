<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Fixtures\Doctrine;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Novel
{
    /**
     * @var Collection<int, Review>
     */
    #[ORM\OneToMany(targetEntity: Review::class, mappedBy: 'novel', cascade: ['persist'])]
    public Collection $reviews;

    public function __construct(
        #[ORM\Id, ORM\Column]
        public int $id,
        #[ORM\Column]
        public string $title,
        #[ORM\Column]
        public int $year,
        #[ORM\ManyToOne]
        public Author $author,
        int $reviews = 0,
        #[ORM\Column]
        public NovelGenre $genre = NovelGenre::ScienceFiction,
        #[ORM\Column(type: 'datetime')]
        public \DateTime $addedAt = new \DateTime('2026-01-01 00:00:00'),
        /** @var list<string> */
        #[ORM\Column(type: 'json')]
        public array $tags = [],
    ) {
        $this->reviews = new ArrayCollection();
        for ($i = 1; $i <= $reviews; ++$i) {
            $this->reviews->add(new Review($id * 10 + $i, $this));
        }
    }
}
