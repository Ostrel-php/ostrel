<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Maker;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Exception\InvalidArgumentException;

final class MakeDtoTest extends MakerTestCase
{
    use BookEntityTrait;

    public function testInputFromAnEntity(): void
    {
        $this->writeEntity();
        $tester = $this->make('ostrel:make:dto', ['name' => 'Book\CreateBook', '--from' => 'Book']);

        $this->assertGenerated('src/Dto/Book/CreateBook.php', <<<'PHP'
            <?php

            declare(strict_types=1);

            namespace App\Dto\Book;

            use App\Entity\Genre;
            use Symfony\Component\Validator\Constraints as Assert;

            final readonly class CreateBook
            {
                /**
                 * @param list<string> $tags
                 */
                public function __construct(
                    #[Assert\NotBlank]
                    #[Assert\Length(max: 200)]
                    public string $title,
                    public Genre $genre,
                    public \DateTimeImmutable $publishedAt,
                    public array $tags,
                    public int $page,
                    #[Assert\Length(max: 255)]
                    public ?string $subtitle = null,
                ) {
                }
            }

            PHP);
        self::assertStringContainsString('id: identifier', $tester->getDisplay());
        self::assertStringContainsString('views: not writable', $tester->getDisplay());
        self::assertStringContainsString('related: type "Doctrine\Common\Collections\Collection" not supported', $tester->getDisplay());
        $this->assertStaticAnalysisPasses('src/Dto');
    }

    public function testPartialFromAnEntity(): void
    {
        $this->writeEntity();
        $this->make('ostrel:make:dto', ['name' => 'Book\UpdateBook', '--type' => 'partial', '--from' => $this->namespace.'\Entity\Book']);

        $this->assertGenerated('src/Dto/Book/UpdateBook.php', <<<'PHP'
            <?php

            declare(strict_types=1);

            namespace App\Dto\Book;

            use App\Entity\Genre;
            use Symfony\Component\Validator\Constraints as Assert;

            final class UpdateBook
            {
                #[Assert\Length(max: 255)]
                public ?string $subtitle;

                #[Assert\NotBlank(allowNull: true)]
                #[Assert\Length(max: 200)]
                public string $title;

                public Genre $genre;

                public \DateTimeImmutable $publishedAt;

                /** @var list<string> */
                public array $tags;

                public int $page;
            }

            PHP);
        $this->assertStaticAnalysisPasses('src/Dto');
    }

    public function testOutputFromAnEntity(): void
    {
        $this->writeEntity();
        $this->make('ostrel:make:dto', ['name' => 'Book\BookView', '--type' => 'output', '--from' => 'Book']);

        $this->assertGenerated('src/Dto/Book/BookView.php', <<<'PHP'
            <?php

            declare(strict_types=1);

            namespace App\Dto\Book;

            use App\Entity\Genre;

            final readonly class BookView
            {
                /**
                 * @param list<string> $tags
                 */
                public function __construct(
                    public int $id,
                    public ?string $subtitle,
                    public string $title,
                    public Genre $genre,
                    public \DateTimeImmutable $publishedAt,
                    public array $tags,
                    public int $page,
                    public int $views,
                ) {
                }
            }

            PHP);
        $this->assertStaticAnalysisPasses('src/Dto');
    }

    public function testFieldsAreAsked(): void
    {
        // Invalid names and types are asked again
        $this->make('ostrel:make:dto', answers: ['Book\CreateBook', 'input', 'note', 'string', 'yes', 'not valid', 'note', 'publishedAt', 'unknown', 'datetime', 'no', 'tags', 'array', 'no', '']);

        $this->assertGenerated('src/Dto/Book/CreateBook.php', <<<'PHP'
            <?php

            declare(strict_types=1);

            namespace App\Dto\Book;

            final readonly class CreateBook
            {
                /**
                 * @param array<mixed> $tags
                 */
                public function __construct(
                    public \DateTimeImmutable $publishedAt,
                    public array $tags,
                    public ?string $note = null,
                ) {
                }
            }

            PHP);
        $this->assertStaticAnalysisPasses('src/Dto');
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function invalidInputProvider(): iterable
    {
        yield 'no name' => [[], 'The name of the DTO is missing.'];
        yield 'no field' => [['name' => 'Book'], 'The fields are missing'];
        yield 'unknown type' => [['name' => 'Book', '--type' => 'filter'], 'must be one of: input, partial, output'];
        yield 'unknown class' => [['name' => 'Book', '--from' => 'Unknown'], 'The class "Unknown" does not exist.'];
        yield 'class without property' => [['name' => 'Book', '--from' => \stdClass::class], 'The class would have no property.'];
    }

    /**
     * @param array<string, string> $input
     */
    #[DataProvider('invalidInputProvider')]
    public function testInvalidInput(array $input, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        $this->make('ostrel:make:dto', $input);
    }
}
