<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Maker;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\Persistence\ManagerRegistry;
use Ostrel\Tests\Fixtures\MakerKernel;
use Ostrel\Tests\Fixtures\TestDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Exception\InvalidArgumentException;

/**
 * Calls the generated API on a real database, created for the test.
 */
final class MakeCrudTest extends MakerTestCase
{
    use BookEntityTrait;

    private const array DTO_CLASSES = ['src/Dto/Book/BookView.php', 'src/Dto/Book/CreateBook.php', 'src/Dto/Book/ReplaceBook.php', 'src/Dto/Book/UpdateBook.php', 'src/Filter/BookFilter.php'];

    private ?TestDatabase $database = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->database = TestDatabase::create();
        file_put_contents($this->directory.'/database-url', $this->database->url);
    }

    protected function tearDown(): void
    {
        $this->database?->drop();

        parent::tearDown();
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function styleProvider(): iterable
    {
        yield 'controller' => ['controller', []];
        yield 'dto' => ['dto', ['src/Handler/Book/CreateBookHandler.php', 'src/Handler/Book/ListBookHandler.php', 'src/Handler/Book/ReplaceBookHandler.php', 'src/Handler/Book/UpdateBookHandler.php']];
    }

    /**
     * @param list<string> $handlers
     */
    #[DataProvider('styleProvider')]
    public function testEveryOperation(string $style, array $handlers): void
    {
        $this->writeEntity();
        $tester = $this->make('ostrel:make:crud', ['entity' => 'Book', '--style' => $style, '--path' => '/books']);
        $this->createSchema();

        foreach (['src/Controller/BookController.php', ...self::DTO_CLASSES, ...$handlers] as $file) {
            self::assertFileExists($this->directory.'/'.$file);
        }
        self::assertSame([] !== $handlers, is_dir($this->directory.'/src/Handler'));
        self::assertStringContainsString('related: type', $tester->getDisplay());
        $this->assertStaticAnalysisPasses('src/Controller', 'src/Dto', 'src/Filter', ...([] !== $handlers ? ['src/Handler'] : []));

        // Create
        $dune = ['title' => 'Dune', 'genre' => 'novel', 'publishedAt' => '1965-08-01T00:00:00+00:00', 'tags' => ['desert'], 'page' => 412, 'subtitle' => 'Book one'];
        self::assertEquals([201, ['id' => 1] + $dune + ['views' => 0]], $this->call('POST', '/books', $dune));
        self::assertSame(201, $this->call('POST', '/books', ['title' => 'Hyperion'] + $dune)[0]);
        self::assertSame(201, $this->call('POST', '/books', ['title' => 'Ubik'] + $dune)[0]);
        self::assertSame(422, $this->call('POST', '/books', ['title' => ''] + $dune)[0]);
        self::assertSame(422, $this->call('POST', '/books', [])[0]);

        // Read
        self::assertEquals([200, ['id' => 1] + $dune + ['views' => 0]], $this->call('GET', '/books/1'));
        self::assertSame(404, $this->call('GET', '/books/99')[0]);
        self::assertSame(404, $this->call('GET', '/books/dune')[0]);
        self::assertSame(404, $this->call('GET', '/books/99999999999999999999')[0]);

        // List
        self::assertSame(['Dune', 'Hyperion', 'Ubik'], $this->titles('/books'));
        self::assertSame(['Ubik', 'Hyperion'], $this->titles('/books?sort=-title&itemsPerPage=2'));
        self::assertSame(['Ubik'], $this->titles('/books?sort=genre&itemsPerPage=2&page=2'));
        self::assertSame(['Hyperion'], $this->titles('/books?title=Hyperion&genre=novel'));
        self::assertSame([], $this->titles('/books?title=Unknown'));
        self::assertSame(400, $this->call('GET', '/books?sort=tags')[0]);
        self::assertSame([], $this->titles('/books?views=99999999999'));

        // Partial update
        self::assertEquals([200, ['id' => 1, 'subtitle' => null] + $dune + ['views' => 0]], $this->call('PATCH', '/books/1', ['subtitle' => null]));
        self::assertEquals([200, ['id' => 1, 'title' => 'Dune Messiah', 'subtitle' => null] + $dune + ['views' => 0]], $this->call('PATCH', '/books/1', ['title' => 'Dune Messiah']));

        // Replace: an absent optional field is cleared
        $replaced = ['title' => 'Endymion', 'genre' => 'novel', 'publishedAt' => '1996-01-01T00:00:00+00:00', 'tags' => [], 'page' => 468];
        self::assertEquals([200, ['id' => 2] + $replaced + ['subtitle' => null, 'views' => 0]], $this->call('PUT', '/books/2', $replaced));
        self::assertSame(422, $this->call('PUT', '/books/2', ['title' => 'Endymion'])[0]);

        // Delete
        self::assertSame([204, null], $this->call('DELETE', '/books/3'));
        self::assertSame(404, $this->call('GET', '/books/3')[0]);
        self::assertSame(['Dune Messiah', 'Endymion'], $this->titles('/books'));
    }

    /**
     * The entity has the name of an attribute, and of variables of the generated code.
     */
    #[DataProvider('conflictingNameProvider')]
    public function testConflictingNames(string $name, string $style): void
    {
        $this->write('src/Entity/'.$name.'.php', <<<PHP
            <?php

            namespace App\\Entity;

            use Doctrine\\ORM\\Mapping as ORM;

            #[ORM\\Entity, ORM\\Table('item')]
            class {$name}
            {
                #[ORM\\Id, ORM\\Column]
                public string \$code = 'a';

                #[ORM\\Column]
                public string \$title;
            }

            PHP);
        $this->make('ostrel:make:crud', ['entity' => $name, '--style' => $style, '--path' => '/items']);
        $this->createSchema();
        $this->assertStaticAnalysisPasses();

        self::assertEquals([201, ['code' => 'a', 'title' => 'One']], $this->call('POST', '/items', ['title' => 'One']));
        self::assertEquals([200, ['code' => 'a', 'title' => 'Two']], $this->call('PATCH', '/items/a', ['title' => 'Two']));
        self::assertSame(['Two'], $this->titles('/items?title=Two'));
        self::assertSame(204, $this->call('DELETE', '/items/a')[0]);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function conflictingNameProvider(): iterable
    {
        yield 'Post, in a controller' => ['Post', 'controller'];
        yield 'Post, on DTOs' => ['Post', 'dto'];
        yield 'Page, in a controller' => ['Page', 'controller'];
        yield 'Sort, on DTOs' => ['Sort', 'dto'];
    }

    public function testGeneratedController(): void
    {
        $this->writeEntity();
        $this->make('ostrel:make:crud', answers: ['Book', 'dto', '']);

        $this->assertGenerated('src/Controller/BookController.php', <<<'PHP'
            <?php

            declare(strict_types=1);

            namespace App\Controller;

            use App\Dto\Book\BookView;
            use App\Entity\Book;
            use Doctrine\ORM\EntityManagerInterface;
            use Ostrel\Attribute\Delete;
            use Ostrel\Attribute\Get;
            use Symfony\Component\ObjectMapper\ObjectMapperInterface;
            use Symfony\Component\Routing\Attribute\Route;

            #[Route('/book')]
            final readonly class BookController
            {
                public function __construct(
                    private EntityManagerInterface $entityManager,
                    private ObjectMapperInterface $objectMapper,
                ) {
                }

                #[Get('/{id:book<\d+>}')]
                public function show(Book $book): BookView
                {
                    return $this->objectMapper->map($book, BookView::class);
                }

                #[Delete('/{id:book<\d+>}')]
                public function delete(Book $book): void
                {
                    $this->entityManager->remove($book);
                    $this->entityManager->flush();
                }
            }

            PHP);
    }

    public function testGeneratedListHandler(): void
    {
        $this->writeEntity();
        $this->make('ostrel:make:crud', ['entity' => 'Book', '--style' => 'dto']);

        $this->assertGenerated('src/Handler/Book/ListBookHandler.php', <<<'PHP'
            <?php

            declare(strict_types=1);

            namespace App\Handler\Book;

            use App\Dto\Book\BookView;
            use App\Entity\Book;
            use App\Filter\BookFilter;
            use Doctrine\ORM\EntityManagerInterface;
            use Ostrel\Attribute\MapFilter;
            use Ostrel\Bridge\Doctrine\QueryFilter;
            use Ostrel\Bridge\Doctrine\QueryPaginator;
            use Ostrel\Pagination\Page;
            use Ostrel\Pagination\Pagination;
            use Ostrel\Sorting\Sort;

            final readonly class ListBookHandler
            {
                public function __construct(
                    private EntityManagerInterface $entityManager,
                    private QueryFilter $queryFilter,
                    private QueryPaginator $queryPaginator,
                ) {
                }

                /**
                 * @return Page<BookView>
                 */
                public function __invoke(Pagination $pagination, Sort $sort, #[MapFilter] BookFilter $filter = new BookFilter()): Page
                {
                    $query = $this->entityManager->createQueryBuilder()->select('e')->from(Book::class, 'e');
                    $this->queryFilter->apply($query, $filter);

                    return $this->queryPaginator->paginate($query, $pagination, $sort, BookView::class);
                }
            }

            PHP);
    }

    public function testCursorList(): void
    {
        $this->writeEntity();
        $this->make('ostrel:make:crud', ['entity' => 'Book', '--path' => '/books', '--pagination' => 'cursor']);
        $this->createSchema();
        $this->assertStaticAnalysisPasses('src/Controller', 'src/Dto', 'src/Filter');

        $controller = (string) file_get_contents($this->directory.'/src/Controller/BookController.php');
        // Rows with NULL in a sorted column would be skipped: the nullable subtitle is not sortable
        self::assertStringContainsString("#[GetList('', pagination: 'cursor', sortable: ['id', 'title', 'genre', 'publishedAt', 'views'], defaultSort: 'id')]", $controller);
        self::assertStringContainsString('return $this->queryPaginator->paginateByCursor($query, $pagination, $sort, BookView::class);', $controller);

        $book = ['genre' => 'novel', 'publishedAt' => '1965-08-01T00:00:00+00:00', 'tags' => [], 'page' => 412];
        foreach (['Dune', 'Hyperion', 'Ubik'] as $title) {
            self::assertSame(201, $this->call('POST', '/books', ['title' => $title] + $book)[0]);
        }

        [, $first] = $this->call('GET', '/books?sort=-title&itemsPerPage=2');
        self::assertSame(['Ubik', 'Hyperion'], array_column(self::arrayOf($first['items'] ?? null), 'title'));
        self::assertSame(['itemsPerPage' => 2], $first['pagination'] ?? null);
        $next = self::arrayOf($first['links'] ?? null)['next'] ?? null;
        self::assertIsString($next);
        self::assertSame(['Dune'], $this->titles($next));
        self::assertSame(400, $this->call('GET', str_replace('sort=-title', 'sort=title', $next))[0]);
        self::assertSame(400, $this->call('GET', '/books?sort=subtitle')[0]);
    }

    public function testApiVersion(): void
    {
        $this->writeEntity();
        $this->make('ostrel:make:crud', ['entity' => 'Book', '--path' => '/books', '--style' => 'dto', '--api-version' => '2']);
        $this->createSchema();
        $this->assertStaticAnalysisPasses('src/Controller', 'src/Dto', 'src/Filter', 'src/Handler');

        self::assertStringContainsString("#[Route('/books')]\n#[ApiVersion('2')]\nfinal readonly class BookController", (string) file_get_contents($this->directory.'/src/Controller/BookController.php'));
        self::assertStringContainsString("#[Post('/books', handler: CreateBookHandler::class, status: 201)]\n#[ApiVersion('2')]\n", (string) file_get_contents($this->directory.'/src/Dto/Book/CreateBook.php'));

        $book = ['title' => 'Dune', 'genre' => 'novel', 'publishedAt' => '1965-08-01T00:00:00+00:00', 'tags' => [], 'page' => 412];
        self::assertSame(201, $this->call('POST', '/v2/books', $book)[0]);
        self::assertSame(200, $this->call('GET', '/v2/books/1')[0]);
        self::assertSame(['Dune'], $this->titles('/v2/books'));
        self::assertSame(404, $this->call('GET', '/books/1')[0]);
    }

    public function testExistingFilesAreKeptAndNothingIsWritten(): void
    {
        $this->writeEntity();
        $this->write('src/Dto/Book/BookView.php', "<?php\n\nnamespace App\\Dto\\Book;\n\nfinal class BookView\n{\n}\n");

        try {
            $this->make('ostrel:make:crud', ['entity' => 'Book']);
            self::fail('The existing DTO must be kept.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('already exists', $e->getMessage());
        }

        self::assertFileDoesNotExist($this->directory.'/src/Controller/BookController.php');
        self::assertFileDoesNotExist($this->directory.'/src/Dto/Book/CreateBook.php');
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function invalidInputProvider(): iterable
    {
        yield 'no entity' => [[], 'The name of the entity is missing.'];
        yield 'unknown class' => [['entity' => 'Unknown'], 'The class "Unknown" does not exist.'];
        yield 'not an entity' => [['entity' => \stdClass::class], 'is not a Doctrine entity'];
        yield 'unknown style' => [['entity' => 'Book', '--style' => 'other'], 'The style must be one of: controller, dto.'];
        yield 'invalid API version' => [['entity' => 'Book', '--api-version' => 'v 2'], 'The API version "v 2" must only contain letters, digits, ".", "_" or "-".'];
        yield 'unknown pagination' => [['entity' => 'Book', '--pagination' => 'offset'], 'The pagination must be one of: page, cursor.'];
        yield 'invalid path' => [['entity' => 'Book', '--path' => '/books/'], 'The path of the collection must start with "/"'];
    }

    /**
     * @param array<string, string> $input
     */
    #[DataProvider('invalidInputProvider')]
    public function testInvalidInput(array $input, string $message): void
    {
        $this->writeEntity();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        $this->make('ostrel:make:crud', $input);
    }

    private function createSchema(): void
    {
        $kernel = new MakerKernel('schema', $this->directory, $this->namespace);
        $kernel->boot();
        try {
            $registry = $kernel->getContainer()->get('doctrine');
            self::assertInstanceOf(ManagerRegistry::class, $registry);
            $manager = $registry->getManager();
            self::assertInstanceOf(EntityManagerInterface::class, $manager);
            (new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
            $manager->getConnection()->close();
        } finally {
            $kernel->shutdown();
            restore_exception_handler();
        }
    }

    /**
     * @param array<string, mixed>|null $payload
     *
     * @return array{int, array<array-key, mixed>|null} The status and the body
     */
    private function call(string $method, string $uri, ?array $payload = null): array
    {
        $response = $this->request($method, $uri, null !== $payload ? json_encode((object) $payload, \JSON_THROW_ON_ERROR) : '');
        $content = (string) $response->getContent();
        self::assertLessThan(500, $response->getStatusCode(), $content);
        $body = '' !== $content ? json_decode($content, true, flags: \JSON_THROW_ON_ERROR) : null;
        self::assertTrue(null === $body || \is_array($body));

        return [$response->getStatusCode(), $body];
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function arrayOf(mixed $value): array
    {
        self::assertIsArray($value);

        return $value;
    }

    /**
     * @return list<mixed>
     */
    private function titles(string $uri): array
    {
        [$status, $body] = $this->call('GET', $uri);
        self::assertSame(200, $status);
        self::assertIsArray($body['items'] ?? null);

        return array_column($body['items'], 'title');
    }
}
