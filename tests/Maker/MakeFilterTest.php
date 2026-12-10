<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Maker;

final class MakeFilterTest extends MakerTestCase
{
    use BookEntityTrait;

    public function testFilterFromAnEntity(): void
    {
        $this->writeEntity();
        $tester = $this->make('ostrel:make:filter', ['name' => 'Book', '--from' => 'Book']);

        $this->assertGenerated('src/Filter/BookFilter.php', <<<'PHP'
            <?php

            declare(strict_types=1);

            namespace App\Filter;

            use App\Entity\Genre;

            final readonly class BookFilter
            {
                /**
                 * @param list<string>|null $tags
                 */
                public function __construct(
                    public ?string $subtitle = null,
                    public ?string $title = null,
                    public ?Genre $genre = null,
                    public ?\DateTimeImmutable $publishedAt = null,
                    public ?array $tags = null,
                    public ?int $views = null,
                ) {
                }
            }

            PHP);
        self::assertStringContainsString('page: reserved for pagination and sorting', $tester->getDisplay());
        $this->assertStaticAnalysisPasses('src/Filter');
    }

    public function testReservedNamesAreRefused(): void
    {
        $tester = $this->make('ostrel:make:filter', answers: ['Book', 'sort', 'author', 'string', '']);

        self::assertStringContainsString('"sort" is reserved for pagination and sorting.', $tester->getDisplay());
        $this->assertGenerated('src/Filter/BookFilter.php', <<<'PHP'
            <?php

            declare(strict_types=1);

            namespace App\Filter;

            final readonly class BookFilter
            {
                public function __construct(
                    public ?string $author = null,
                ) {
                }
            }

            PHP);
        $this->assertStaticAnalysisPasses('src/Filter');
    }
}
