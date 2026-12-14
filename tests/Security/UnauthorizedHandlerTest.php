<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Security;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class UnauthorizedHandlerTest extends KernelTestCase
{
    public function testMissingTokenIsAProblem(): void
    {
        $response = self::request(null);

        self::assertSame(401, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
        self::assertSame('Bearer', $response->headers->get('WWW-Authenticate'));
        self::assertSame('Authentication is required to access this resource.', self::problem($response)['detail']);
    }

    public function testInvalidTokenIsAProblem(): void
    {
        $response = self::request('wrong');

        self::assertSame(401, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
        self::assertSame('Invalid credentials.', self::problem($response)['detail']);
    }

    /**
     * The negotiation runs after the firewall.
     */
    public function testMissingTokenComesBeforeAnUnacceptableFormat(): void
    {
        $response = self::request(null, 'text/html');

        self::assertSame(401, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
    }

    public function testOpenApiDocumentIsProtectedByAccessControl(): void
    {
        $kernel = self::bootKernel(['environment' => 'security', 'debug' => false]);

        self::assertSame(401, $kernel->handle(Request::create('/openapi.json'))->getStatusCode());
        self::assertSame(200, $kernel->handle(Request::create('/openapi.json', server: ['HTTP_AUTHORIZATION' => 'Bearer valid']))->getStatusCode());
    }

    public function testValidTokenPasses(): void
    {
        self::assertSame(200, self::request('valid')->getStatusCode());
    }

    public function testProblemFollowsTheNegotiatedFormat(): void
    {
        $response = self::request(null, 'application/xml');

        self::assertSame('application/problem+xml', $response->headers->get('Content-Type'));
    }

    /**
     * @return array<string, mixed>
     */
    private static function problem(Response $response): array
    {
        /** @var array<string, mixed> $problem */
        $problem = json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR);

        return $problem;
    }

    private static function request(?string $token, string $accept = 'application/json'): Response
    {
        $kernel = self::bootKernel(['environment' => 'security', 'debug' => false]);
        $request = Request::create('/secured', server: ['HTTP_ACCEPT' => $accept] + (null !== $token ? ['HTTP_AUTHORIZATION' => 'Bearer '.$token] : []));

        return $kernel->handle($request);
    }
}
