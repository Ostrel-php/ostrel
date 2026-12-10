<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Maker;

use Ostrel\Pagination\Pagination;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Exception\InvalidArgumentException;

final class MakeHandlerTest extends MakerTestCase
{
    public function testHandlerOfAnInputDto(): void
    {
        $this->write('src/Dto/Book/CreateBook.php', <<<'PHP'
            <?php

            namespace App\Dto\Book;

            use Symfony\Component\Validator\Constraints as Assert;

            /**
             * A new book.
             */
            final readonly class CreateBook
            {
                public function __construct(
                    #[Assert\NotBlank]
                    public string $title,
                ) {
                }
            }

            PHP);
        $this->make('ostrel:make:handler', ['dto' => 'Book\CreateBook']);

        $this->assertGenerated('src/Handler/Book/CreateBookHandler.php', <<<'PHP'
            <?php

            declare(strict_types=1);

            namespace App\Handler\Book;

            use App\Dto\Book\CreateBook;
            use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;

            final readonly class CreateBookHandler
            {
                public function __invoke(#[MapRequestPayload] CreateBook $input): void
                {
                    // TODO: use the input, and return an output DTO
                }
            }

            PHP);
        $this->assertGenerated('src/Dto/Book/CreateBook.php', <<<'PHP'
            <?php

            namespace App\Dto\Book;

            use App\Handler\Book\CreateBookHandler;
            use Ostrel\Attribute\Post;
            use Symfony\Component\Validator\Constraints as Assert;

            /**
             * A new book.
             */
            #[Post('/book', handler: CreateBookHandler::class, status: 201)]
            final readonly class CreateBook
            {
                public function __construct(
                    #[Assert\NotBlank]
                    public string $title,
                ) {
                }
            }

            PHP);

        self::assertSame(201, $this->request('POST', '/book', '{"title":"Dune"}')->getStatusCode());
        self::assertSame(422, $this->request('POST', '/book', '{"title":""}')->getStatusCode());
        $this->assertStaticAnalysisPasses();
    }

    public function testHandlerOfAPartialUpdate(): void
    {
        $this->write('src/Dto/Book/UpdateBook.php', "<?php\n\nnamespace App\\Dto\\Book;\n\nfinal class UpdateBook\n{\n    public string \$title;\n}\n");
        // The method and the path guessed are accepted
        $this->make('ostrel:make:handler', answers: ['Book\UpdateBook', '', '']);

        $this->assertGenerated('src/Dto/Book/UpdateBook.php', "<?php\n\nnamespace App\\Dto\\Book;\n\nuse App\\Handler\\Book\\UpdateBookHandler;\nuse Ostrel\\Attribute\\Patch;\n\n#[Patch('/book/{id}', handler: UpdateBookHandler::class)]\nfinal class UpdateBook\n{\n    public string \$title;\n}\n");
        self::assertStringContainsString('__invoke(string $id, #[MapRequestPayload] UpdateBook $input): void', (string) file_get_contents($this->directory.'/src/Handler/Book/UpdateBookHandler.php'));
        self::assertSame(204, $this->request('PATCH', '/book/1', '{}')->getStatusCode());
        $this->assertStaticAnalysisPasses();
    }

    public function testHandlerOfAFilter(): void
    {
        $this->write('src/Filter/BookFilter.php', "<?php\n\nnamespace App\\Filter;\n\nfinal readonly class BookFilter\n{\n    public function __construct(public ?string \$author = null)\n    {\n    }\n}\n");
        $this->make('ostrel:make:handler', ['dto' => 'BookFilter', '--path' => '/books']);

        self::assertFileExists($this->directory.'/src/Handler/Book/ListBookHandler.php');
        self::assertStringContainsString("#[GetList('/books', handler: ListBookHandler::class)]\nfinal readonly class BookFilter", (string) file_get_contents($this->directory.'/src/Filter/BookFilter.php'));
        $response = $this->request('GET', '/books?author=Herbert');
        self::assertSame(200, $response->getStatusCode());
        self::assertStringStartsWith('{"items":[]', (string) $response->getContent());
        $this->assertStaticAnalysisPasses();
    }

    public function testInvalidInputChangesNothing(): void
    {
        $dto = "<?php\n\nnamespace App\\Dto;\n\nfinal class CreateBook\n{\n}\n";
        $handler = "<?php\n\nnamespace App\\Handler;\n\nfinal class CreateBookHandler\n{\n}\n";
        $this->write('src/Dto/CreateBook.php', $dto);
        $this->write('src/Handler/CreateBookHandler.php', $handler);

        try {
            $this->make('ostrel:make:handler', ['dto' => 'CreateBook']);
            self::fail('The existing handler must be kept.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('already exists', $e->getMessage());
        }

        $this->assertGenerated('src/Dto/CreateBook.php', $dto);
        $this->assertGenerated('src/Handler/CreateBookHandler.php', $handler);
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function invalidInputProvider(): iterable
    {
        yield 'no DTO' => [[], 'The name of the DTO is missing.'];
        yield 'unknown DTO' => [['dto' => 'Unknown'], 'The DTO "Unknown" does not exist'];
        yield 'class of a package' => [['dto' => Pagination::class], 'does not belong to the application'];
        yield 'unknown method' => [['dto' => 'CreateBook', '--method' => 'delete'], 'must be one of: post, put, patch, get-list'];
        yield 'relative path' => [['dto' => 'CreateBook', '--path' => 'books'], 'must start with "/"'];
    }

    /**
     * @param array<string, string> $input
     */
    #[DataProvider('invalidInputProvider')]
    public function testInvalidInput(array $input, string $message): void
    {
        $this->write('src/Dto/CreateBook.php', "<?php\n\nnamespace App\\Dto;\n\nfinal class CreateBook\n{\n}\n");

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        $this->make('ostrel:make:handler', $input);
    }
}
