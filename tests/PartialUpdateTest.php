<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The behavior of the Symfony components that partial updates rely on (ADR 0018).
 */
final class PartialUpdateTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function payloadProvider(): iterable
    {
        yield 'empty' => ['{}', '{"title":"Dune","subtitle":"Book one"}'];
        yield 'one field' => ['{"title":"Dune Messiah"}', '{"title":"Dune Messiah","subtitle":"Book one"}'];
        yield 'cleared field' => ['{"subtitle":null}', '{"title":"Dune","subtitle":null}'];
        yield 'every field' => ['{"title":"Dune Messiah","subtitle":"Book two"}', '{"title":"Dune Messiah","subtitle":"Book two"}'];
    }

    #[DataProvider('payloadProvider')]
    public function testOnlyTheFieldsSentAreChanged(string $payload, string $expected): void
    {
        $response = self::patch($payload);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame($expected, $response->getContent());
    }

    public function testMergePatchMediaTypeIsAccepted(): void
    {
        self::assertSame('{"title":"Dune","subtitle":null}', self::patch('{"subtitle":null}', 'application/merge-patch+json')->getContent());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidPayloadProvider(): iterable
    {
        yield 'null for a type that is not nullable' => ['{"title":null}', 'title'];
        yield 'blank' => ['{"title":""}', 'title'];
        yield 'too long' => ['{"subtitle":"A subtitle that is too long"}', 'subtitle'];
    }

    #[DataProvider('invalidPayloadProvider')]
    public function testFieldsSentAreValidated(string $payload, string $property): void
    {
        $response = self::patch($payload);

        self::assertSame(422, $response->getStatusCode());
        self::assertStringContainsString('"propertyPath":"'.$property.'"', (string) $response->getContent());
    }

    private static function patch(string $payload, string $contentType = 'application/json'): Response
    {
        return self::bootKernel()->handle(Request::create('/dto/books/1', 'PATCH', server: ['CONTENT_TYPE' => $contentType, 'HTTP_ACCEPT' => 'application/json'], content: $payload));
    }
}
