<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Bridge\Doctrine;

use Ostrel\OpenApi\OpenApiDocument;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;

/**
 * Entities loaded by Symfony from the path of Ostrel routes (ADR 0019).
 */
final class EntityArgumentTest extends DoctrineTestCase
{
    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function requestProvider(): iterable
    {
        yield 'identifier' => ['GET', '/novels/1', 200];
        yield 'unknown identifier' => ['GET', '/novels/99', 404];
        yield 'identifier out of range' => ['GET', '/novels/99999999999999999999', 404];
        yield 'other field' => ['GET', '/novels/by-title/Dune', 200];
        yield 'other field with invalid characters' => ['GET', '/novels/by-title/%FF', 404];
        yield '#[MapEntity] with a mapping' => ['GET', '/novels/1/1965/mapped', 200];
        yield '#[MapEntity] with a mapping, out of range' => ['GET', '/novels/1/99999999999/mapped', 404];
        yield '#[MapEntity] with an identifier' => ['GET', '/novels/1/identified', 200];
        yield '#[MapEntity] with a malformed identifier' => ['GET', '/novels/dune/identified', 404];
        yield 'nullable argument' => ['DELETE', '/novels/optional/99999999999', 204];
    }

    #[DataProvider('requestProvider')]
    public function testRequest(string $method, string $uri, int $status): void
    {
        self::assertNotNull(self::$kernel);
        $response = self::$kernel->handle(Request::create($uri, $method, server: ['HTTP_ACCEPT' => 'application/json']));

        self::assertSame($status, $response->getStatusCode(), (string) $response->getContent());
        if (404 === $status) {
            self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
        }
    }

    /**
     * PostgreSQL aborts a transaction on an error: the lookup runs in a savepoint.
     */
    public function testOpenTransactionStaysUsable(): void
    {
        self::assertNotNull(self::$kernel);
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();
        try {
            $response = self::$kernel->handle(Request::create('/novels/99999999999999999999', server: ['HTTP_ACCEPT' => 'application/json']));

            self::assertSame(404, $response->getStatusCode());
            self::assertSame(1, $connection->fetchOne('SELECT 1'));
        } finally {
            $connection->rollBack();
        }
    }

    public function testEntityMappedInXmlIsNotSerialized(): void
    {
        self::assertNotNull(self::$kernel);
        $response = self::$kernel->handle(Request::create('/novels/magazine', server: ['HTTP_ACCEPT' => 'application/json']));

        self::assertSame(500, $response->getStatusCode());
        self::assertStringContainsString('cannot be serialized by an Ostrel route', (string) $response->getContent());
    }

    /**
     * @return iterable<string, array{string, string, array<string, string>, bool}>
     */
    public static function operationProvider(): iterable
    {
        yield 'identifier' => ['/novels/{id}', 'get', ['id' => 'integer'], true];
        yield 'other field' => ['/novels/by-title/{title}', 'get', ['title' => 'string'], true];
        yield '#[MapEntity] with a mapping' => ['/novels/{novelId}/{year}/mapped', 'get', ['novelId' => 'integer', 'year' => 'integer'], true];
        yield '#[MapEntity] with an identifier' => ['/novels/{novelId}/identified', 'get', ['novelId' => 'integer'], true];
        yield 'nullable argument' => ['/novels/optional/{id}', 'delete', ['id' => 'integer'], false];
        yield 'no entity' => ['/novels/magazine', 'get', [], false];
    }

    /**
     * @param array<string, string> $types
     */
    #[DataProvider('operationProvider')]
    public function testOpenApi(string $path, string $method, array $types, bool $notFound): void
    {
        $document = self::getContainer()->get('ostrel.openapi.document');
        self::assertInstanceOf(OpenApiDocument::class, $document);
        /** @var array{paths: array<string, array<string, array{parameters?: list<array{name: string, schema: array<string, mixed>}>, responses: array<int, mixed>}>>} $content */
        $content = json_decode($document->json(), true, flags: \JSON_THROW_ON_ERROR);
        $operation = $content['paths'][$path][$method];

        $described = [];
        foreach ($operation['parameters'] ?? [] as $parameter) {
            $described[$parameter['name']] = $parameter['schema']['type'] ?? null;
        }
        self::assertSame($types, $described);
        self::assertSame($notFound, isset($operation['responses'][404]));
    }
}
