<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Maker;

trait BookEntityTrait
{
    private function writeEntity(): void
    {
        $this->write('src/Entity/Genre.php', "<?php\n\nnamespace App\\Entity;\n\nenum Genre: string\n{\n    case Novel = 'novel';\n}\n");
        $this->write('src/Entity/Book.php', <<<'PHP'
            <?php

            namespace App\Entity;

            use Doctrine\Common\Collections\ArrayCollection;
            use Doctrine\Common\Collections\Collection;
            use Doctrine\ORM\Mapping as ORM;

            #[ORM\Entity]
            class Book
            {
                #[ORM\Id, ORM\GeneratedValue, ORM\Column]
                private ?int $id = null;

                #[ORM\Column(length: 255, nullable: true)]
                public ?string $subtitle = null;

                // Required, whatever the PHP type says
                #[ORM\Column(length: 200)]
                public ?string $title = null;

                #[ORM\Column]
                public ?Genre $genre = null;

                #[ORM\Column]
                public ?\DateTimeImmutable $publishedAt = null;

                /** @var list<string> */
                #[ORM\Column]
                public array $tags = [];

                #[ORM\Column]
                public int $page = 1;

                #[ORM\Column]
                private int $views = 0;

                /** @var Collection<int, Book> */
                #[ORM\ManyToMany(targetEntity: self::class)]
                public Collection $related;

                public function __construct()
                {
                    $this->related = new ArrayCollection();
                }

                public function getId(): ?int
                {
                    return $this->id;
                }

                public function getViews(): int
                {
                    return $this->views;
                }
            }

            PHP);
    }
}
