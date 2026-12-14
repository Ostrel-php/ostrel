<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\OpenApi;

use Ostrel\OpenApi\OpenApiDocument;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Yaml\Yaml;

final class OpenApiTest extends KernelTestCase
{
    private const string PROBLEM = '#/components/schemas/Problem';

    public function testDocumentHeader(): void
    {
        $document = self::document();

        self::assertSame('3.1.2', self::at($document, 'openapi'));
        self::assertSame(['title' => 'Library', 'version' => '2.1.0', 'description' => 'Books.'], self::at($document, 'info'));
    }

    public function testOperationIsDescribedFromThePhpDoc(): void
    {
        $operation = self::operation('/library/books', 'get');

        self::assertSame('library_books', self::at($operation, 'operationId'));
        self::assertSame(['Library'], self::at($operation, 'tags'));
        self::assertSame('List the books.', self::at($operation, 'summary'));
        self::assertSame('Filtered by author, tags and price.', self::at($operation, 'description'));
        self::assertArrayNotHasKey('deprecated', $operation);
        self::assertTrue(self::at(self::operation('/library/books/{slug}', 'delete'), 'deprecated'));
    }

    public function testPathParameters(): void
    {
        self::assertSame([[
            'name' => 'id',
            'in' => 'path',
            'required' => true,
            'description' => 'Identifier of the book',
            'schema' => ['type' => 'integer'],
        ]], self::at(self::operation('/library/books/{id}', 'get'), 'parameters'));

        self::assertSame(['type' => 'string'], self::at(self::operation('/library/books/{slug}', 'delete'), 'parameters', 0, 'schema'));
    }

    public function testCollectionParameters(): void
    {
        $parameters = array_column(self::arrayAt(self::operation('/library/books', 'get'), 'parameters'), null, 'name');

        self::assertSame(['author', 'tags[]', 'price[gte]', 'price[lte]', 'condition', 'page', 'itemsPerPage', 'sort'], array_keys($parameters));
        self::assertSame(['name' => 'author', 'in' => 'query', 'required' => false, 'description' => 'Name of the author.', 'schema' => ['type' => 'string']], self::at($parameters, 'author'));
        self::assertSame(['type' => 'array', 'items' => ['type' => 'string']], self::at($parameters, 'tags[]', 'schema'));
        self::assertSame(['type' => 'integer'], self::at($parameters, 'price[gte]', 'schema'));
        self::assertSame(['type' => 'string', 'enum' => ['new', 'used']], self::at($parameters, 'condition', 'schema'));
        self::assertSame(['type' => 'integer', 'minimum' => 1, 'default' => 1], self::at($parameters, 'page', 'schema'));
        self::assertSame(['type' => 'integer', 'minimum' => 1, 'default' => 20], self::at($parameters, 'itemsPerPage', 'schema'));
        self::assertSame('Page size, lowered to 500 when larger.', self::at($parameters, 'itemsPerPage', 'description'));
        self::assertSame('form', self::at($parameters, 'sort', 'style'));
        self::assertFalse(self::at($parameters, 'sort', 'explode'));
        self::assertSame([
            'type' => 'array',
            'items' => ['type' => 'string', 'enum' => ['title', '-title', 'year', '-year']],
            'uniqueItems' => true,
            'default' => ['-year'],
        ], self::at($parameters, 'sort', 'schema'));
    }

    public function testPaginatedCollectionResponse(): void
    {
        $response = self::arrayAt(self::operation('/library/books', 'get'), 'responses', '200');

        self::assertSame(['application/json', 'application/xml'], array_keys(self::arrayAt($response, 'content')));
        self::assertSame(['items', 'pagination', 'links'], self::at($response, 'content', 'application/json', 'schema', 'required'));
        self::assertSame(['$ref' => '#/components/schemas/LibraryBook'], self::at($response, 'content', 'application/json', 'schema', 'properties', 'items', 'items'));
        self::assertArrayHasKey('Link', self::arrayAt($response, 'headers'));
    }

    public function testCursorCollection(): void
    {
        $operation = self::operation('/library/feed', 'get');
        $parameters = array_column(self::arrayAt($operation, 'parameters'), null, 'name');
        $schema = self::arrayAt($operation, 'responses', '200', 'content', 'application/json', 'schema');

        self::assertSame(['cursor', 'itemsPerPage'], array_keys($parameters));
        self::assertSame(['type' => 'string', 'minLength' => 1], self::at($parameters, 'cursor', 'schema'));
        self::assertSame(['items', 'pagination', 'links'], self::at($schema, 'required'));
        self::assertSame(['$ref' => '#/components/schemas/CursorCollectionPagination'], self::at($schema, 'properties', 'pagination'));
        self::assertSame(['itemsPerPage'], array_keys(self::arrayAt(self::document(), 'components', 'schemas', 'CursorCollectionPagination', 'properties')));
        self::assertSame(['self', 'first', 'prev', 'next'], array_keys(self::arrayAt(self::document(), 'components', 'schemas', 'CursorCollectionLinks', 'properties')));
        self::assertArrayHasKey('400', self::arrayAt($operation, 'responses'));
    }

    public function testExceptionWhoseStatusCannotBeKnownIsReported(): void
    {
        self::bootKernel(['environment' => 'openapi_unknown_status']);
        $document = self::getContainer()->get('ostrel.openapi.document');
        self::assertInstanceOf(OpenApiDocument::class, $document);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The status of the exception "Ostrel\Tests\Fixtures\OpenApi\PaymentFailed", declared in the #[ApiDoc] of "Ostrel\Tests\Fixtures\OpenApi\UnknownStatusController::secret()", cannot be known without building it: set it with #[Problem(status: ...)] on the exception, or under "framework.exceptions".');

        $document->json();
    }

    public function testUploadedFiles(): void
    {
        $operation = self::operation('/library/books/{id}/cover', 'post');
        $file = ['type' => 'string', 'contentMediaType' => 'application/octet-stream'];

        self::assertSame([
            'required' => true,
            'content' => ['multipart/form-data' => [
                'schema' => [
                    'type' => 'object',
                    'properties' => ['cover' => $file, 'scans' => ['type' => 'array', 'items' => $file]],
                    'required' => ['cover'],
                ],
                'encoding' => ['cover' => ['contentType' => 'image/png, image/jpeg']],
            ]],
        ], self::at($operation, 'requestBody'));
        self::assertArrayHasKey('422', self::arrayAt($operation, 'responses'));
        self::assertArrayNotHasKey('415', self::arrayAt($operation, 'responses'));
        // Symfony exceptions built with their status: known without building them
        self::assertArrayHasKey('401', self::arrayAt($operation, 'responses'));
        self::assertArrayHasKey('405', self::arrayAt($operation, 'responses'));
    }

    public function testHiddenOperationIsLeftOut(): void
    {
        self::assertArrayNotHasKey('/library/internal', self::arrayAt(self::document(), 'paths'));
    }

    public function testRoutesSharingAPathAndAMethodAreReported(): void
    {
        self::bootKernel(['environment' => 'openapi_duplicate']);
        $document = self::getContainer()->get('ostrel.openapi.document');
        self::assertInstanceOf(OpenApiDocument::class, $document);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The routes "shelf_public" and "shelf_internal" share the path "/shelf" and the method GET: the OpenAPI document can only describe one of them. Leave one out with #[ApiDoc(hidden: true)].');

        $document->json();
    }

    public function testCollectionWithoutPagination(): void
    {
        $operation = self::operation('/library/genres', 'get');
        $schema = self::arrayAt($operation, 'responses', '200', 'content', 'application/json', 'schema');

        self::assertArrayNotHasKey('parameters', $operation);
        self::assertSame(['items'], self::at($schema, 'required'));
        self::assertSame(['type' => 'string'], self::at($schema, 'properties', 'items', 'items'));
        self::assertArrayNotHasKey('400', self::arrayAt($operation, 'responses'));
    }

    public function testSuccessResponses(): void
    {
        $created = self::arrayAt(self::operation('/library/books', 'post'), 'responses');
        self::assertSame(['$ref' => '#/components/schemas/LibraryBook'], self::at($created, '201', 'content', 'application/json', 'schema'));
        self::assertArrayNotHasKey('200', $created);

        self::assertSame(['description' => 'No Content'], self::at(self::operation('/library/books/{slug}', 'delete'), 'responses', '204'));
        self::assertSame(['description' => 'OK'], self::at(self::operation('/library/cover', 'get'), 'responses', '200'));
        self::assertSame(['$ref' => '#/components/schemas/LibraryBookSummary'], self::at(self::operation('/library/summary', 'get'), 'responses', '200', 'content', 'application/json', 'schema'));
    }

    public function testRequestBody(): void
    {
        self::assertSame([
            'required' => true,
            'content' => [
                'application/json' => ['schema' => ['$ref' => '#/components/schemas/NewLibraryBook']],
                'application/xml' => ['schema' => ['$ref' => '#/components/schemas/NewLibraryBook']],
            ],
        ], self::at(self::operation('/library/books', 'post'), 'requestBody'));
    }

    public function testProblems(): void
    {
        $problem = ['schema' => ['$ref' => self::PROBLEM]];

        $responses = self::arrayAt(self::operation('/library/books', 'post'), 'responses');
        self::assertSame([201, 400, 406, 415, 422], array_keys($responses));
        self::assertSame(['application/problem+json' => $problem, 'application/problem+xml' => $problem], self::at($responses, '422', 'content'));
        self::assertSame([200, 400, 406], array_keys(self::arrayAt(self::operation('/library/books', 'get'), 'responses')));

        // A route with a fixed format is not negotiated
        self::assertSame([200], array_keys(self::arrayAt(self::operation('/library/cover', 'get'), 'responses')));
    }

    public function testDeclaredProblems(): void
    {
        $responses = self::at(self::operation('/library/books/{id}', 'get'), 'responses');

        self::assertSame(['$ref' => '#/components/schemas/OutOfStock'], self::at($responses, '409', 'content', 'application/problem+json', 'schema'));
        // "framework.exceptions" takes precedence over #[Problem]
        self::assertSame(['$ref' => self::PROBLEM], self::at($responses, '418', 'content', 'application/problem+json', 'schema'));

        self::assertSame(['allOf' => [
            ['$ref' => self::PROBLEM],
            [
                'type' => 'object',
                'properties' => [
                    'type' => ['const' => 'https://api.example.com/problems/out-of-stock'],
                    'title' => ['const' => 'Out of stock'],
                    'sku' => ['type' => 'string'],
                    'alternatives' => ['type' => 'array', 'items' => ['type' => 'string']],
                ],
                'required' => ['sku'],
            ],
        ]], self::at(self::document(), 'components', 'schemas', 'OutOfStock'));
    }

    public function testSchemas(): void
    {
        $book = self::at(self::document(), 'components', 'schemas', 'LibraryBook');

        self::assertSame('A book of the library.', self::at($book, 'description'));
        self::assertSame(['title', 'year', 'format'], self::at($book, 'required'));
        self::assertSame(['type' => 'string', 'enum' => ['paperback', 'hardcover']], self::at($book, 'properties', 'format'));
        self::assertSame(['type' => ['string', 'null'], 'format' => 'date-time'], self::at($book, 'properties', 'publishedAt'));
    }

    public function testConstraints(): void
    {
        $schema = self::at(self::document(), 'components', 'schemas', 'NewLibraryBook');
        $properties = self::arrayAt($schema, 'properties');

        self::assertSame(['title', 'year', 'format', 'price'], self::at($schema, 'required'));
        self::assertSame(['description' => 'Title of the book.', 'type' => 'string', 'minLength' => 1, 'maxLength' => 200], self::at($properties, 'title'));
        self::assertSame(['type' => 'integer', 'minimum' => 1450, 'maximum' => 2100], self::at($properties, 'year'));
        self::assertSame(['type' => 'string', 'enum' => ['novel', 'essay']], self::at($properties, 'genre'));
        self::assertSame(['description' => 'Who to contact about the book', 'type' => ['string', 'null'], 'format' => 'email'], self::at($properties, 'contact'));
        self::assertSame(['description' => 'Free keywords', 'type' => 'array', 'items' => ['type' => 'string', 'maxLength' => 20], 'maxItems' => 5, 'uniqueItems' => true], self::at($properties, 'tags'));
        self::assertSame(['type' => ['string', 'null'], 'pattern' => '^(?:\d{13})$'], self::at($properties, 'isbn'));
        self::assertSame(['type' => ['integer', 'null'], 'exclusiveMinimum' => 0, 'multipleOf' => 5], self::at($properties, 'pages'));
        // NotNull removes null
        self::assertSame(['$ref' => '#/components/schemas/LibraryPrice'], self::at($properties, 'price'));
        // Not an RFC 3339 date-time, nor a constraint with an equivalent
        self::assertSame(['type' => ['string', 'null']], self::at($properties, 'receivedAt'));
        self::assertSame(['type' => ['string', 'null']], self::at($properties, 'note'));

        self::assertSame(['type' => 'number', 'minimum' => 0], self::at(self::document(), 'components', 'schemas', 'LibraryPrice', 'properties', 'amount'));
    }

    public function testPartialUpdate(): void
    {
        $operation = self::operation('/dto/books/{id}', 'patch');
        $schema = self::arrayAt(self::document(), 'components', 'schemas', 'UpdateBook');

        self::assertSame(['$ref' => '#/components/schemas/UpdateBook'], self::at($operation, 'requestBody', 'content', 'application/json', 'schema'));
        self::assertTrue(self::at($operation, 'requestBody', 'required'));
        self::assertArrayHasKey('422', self::arrayAt($operation, 'responses'));
        self::assertArrayNotHasKey('required', $schema);
        self::assertSame(['title' => ['type' => 'string', 'minLength' => 1], 'subtitle' => ['type' => ['string', 'null'], 'maxLength' => 20]], self::at($schema, 'properties'));
    }

    public function testPartialUpdateOfAClassAlsoUsedAsAWhole(): void
    {
        $schemas = self::arrayAt(self::document(), 'components', 'schemas');

        self::assertSame(['$ref' => '#/components/schemas/NewLibraryBook-Partial'], self::at(self::operation('/library/books/{id}', 'patch'), 'requestBody', 'content', 'application/json', 'schema'));
        // "price" is only required by its constraint
        self::assertSame(['title', 'year', 'format'], self::at($schemas, 'NewLibraryBook-Partial', 'required'));
        self::assertSame(['title', 'year', 'format', 'price'], self::at($schemas, 'NewLibraryBook', 'required'));

        // The same schema is shared
        self::assertSame(['$ref' => '#/components/schemas/LibraryPrice'], self::at(self::operation('/library/prices/{id}', 'patch'), 'requestBody', 'content', 'application/json', 'schema'));
        self::assertArrayNotHasKey('LibraryPrice-Partial', $schemas);
    }

    public function testRoutesDeclaredOnDtos(): void
    {
        $operation = self::operation('/dto/books', 'post');

        self::assertSame(['CreateBook'], self::at($operation, 'tags'));
        self::assertSame(['$ref' => '#/components/schemas/CreateBook'], self::at($operation, 'requestBody', 'content', 'application/json', 'schema'));
        self::assertSame(['$ref' => '#/components/schemas/BookView'], self::at($operation, 'responses', '201', 'content', 'application/json', 'schema'));
        self::assertSame(['type' => 'integer'], self::at(self::operation('/dto/books/{id}', 'put'), 'parameters', 0, 'schema'));
    }

    public function testProcessorsChangeTheDocument(): void
    {
        self::assertSame(['bearer' => ['type' => 'http', 'scheme' => 'bearer']], self::at(self::document(), 'components', 'securitySchemes'));
    }

    public function testDocumentIsServedAtTheConfiguredPath(): void
    {
        $kernel = self::bootKernel(['environment' => 'openapi']);
        $response = $kernel->handle(Request::create('/openapi.json'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/json', $response->headers->get('Content-Type'));
        self::assertSame(self::document(), json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR));
    }

    public function testDocumentIsNotServedByDefault(): void
    {
        $kernel = self::bootKernel();

        self::assertSame(404, $kernel->handle(Request::create('/openapi.json'), HttpKernelInterface::MAIN_REQUEST, true)->getStatusCode());
    }

    public function testDumpCommandWritesJson(): void
    {
        $tester = self::command();
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString("\n    \"openapi\": \"3.1.2\",\n", $tester->getDisplay());
        self::assertSame(self::document(), json_decode($tester->getDisplay(), true, flags: \JSON_THROW_ON_ERROR));
    }

    public function testDumpCommandWritesYaml(): void
    {
        $tester = self::command();
        $tester->execute(['--format' => 'yaml']);

        $tester->assertCommandIsSuccessful();
        self::assertSame(self::document(), Yaml::parse($tester->getDisplay()));
    }

    public function testDumpCommandWritesAFile(): void
    {
        $file = sys_get_temp_dir().'/ostrel-openapi-'.bin2hex(random_bytes(4)).'.json';
        $tester = self::command();
        $tester->execute(['--output' => $file]);

        $tester->assertCommandIsSuccessful();
        self::assertSame(self::document(), json_decode((string) file_get_contents($file), true, flags: \JSON_THROW_ON_ERROR));
        unlink($file);
    }

    public function testDumpCommandRejectsUnknownFormats(): void
    {
        $tester = self::command();

        self::assertSame(2, $tester->execute(['--format' => 'xml']));
    }

    public function testPathMustBeAbsolute(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        self::bootKernel(['environment' => 'invalid_openapi_path']);
    }

    /**
     * @return array<string, mixed>
     */
    private static function document(): array
    {
        self::bootKernel(['environment' => 'openapi']);
        $document = self::getContainer()->get('ostrel.openapi.document');
        self::assertInstanceOf(OpenApiDocument::class, $document);

        /** @var array<string, mixed> $decoded */
        $decoded = json_decode($document->json(), true, flags: \JSON_THROW_ON_ERROR);

        return $decoded;
    }

    /**
     * @return array<string, mixed>
     */
    private static function operation(string $path, string $method): array
    {
        /** @var array<string, mixed> $operation */
        $operation = self::arrayAt(self::document(), 'paths', $path, $method);

        return $operation;
    }

    /**
     * The value at the given keys of nested arrays.
     */
    private static function at(mixed $value, string|int ...$keys): mixed
    {
        foreach ($keys as $key) {
            self::assertIsArray($value);
            self::assertArrayHasKey($key, $value);
            $value = $value[$key];
        }

        return $value;
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function arrayAt(mixed $value, string|int ...$keys): array
    {
        $value = self::at($value, ...$keys);
        self::assertIsArray($value);

        return $value;
    }

    private static function command(): CommandTester
    {
        $application = new Application(self::bootKernel(['environment' => 'openapi']));

        return new CommandTester($application->find('ostrel:openapi:dump'));
    }
}
