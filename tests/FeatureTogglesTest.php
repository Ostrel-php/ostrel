<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests;

use Ostrel\OpenApi\OpenApiDocument;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Exception\LogicException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * The "enabled" toggles of the view layer, errors and OpenAPI (ADR 0015).
 */
final class FeatureTogglesTest extends KernelTestCase
{
    public function testEveryFeatureIsEnabledByDefault(): void
    {
        self::bootKernel();
        $container = self::getContainer();

        self::assertTrue($container->has('ostrel.view.view_listener'));
        self::assertTrue($container->has('ostrel.error.renderer'));
        self::assertTrue($container->has('ostrel.openapi.document'));
    }

    public function testViewCanBeDisabled(): void
    {
        $kernel = self::bootKernel(['environment' => 'no_view']);

        self::assertFalse(self::getContainer()->has('ostrel.view.view_listener'));
        self::assertFalse(self::getContainer()->has('ostrel.view.format_negotiation_listener'));

        // A returned object is no longer serialized
        $response = $kernel->handle(Request::create('/view/book'), HttpKernelInterface::MAIN_REQUEST, true);
        self::assertSame(500, $response->getStatusCode());
        self::assertSame(200, $kernel->handle(Request::create('/ping'))->getStatusCode());
    }

    public function testRoutesRelyingOnTheViewLayerAreRejectedWithoutIt(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageMatches('/uses (#\[GetList\]|the "status" argument), which requires the view layer: enable "ostrel.view"/');

        self::bootKernel(['environment' => 'view_routes_without_view']);
    }

    public function testOpenApiRequiresTheViewLayer(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('disable "ostrel.openapi" too, or enable "ostrel.view"');

        self::bootKernel(['environment' => 'openapi_without_view']);
    }

    public function testErrorsCanBeDisabled(): void
    {
        $kernel = self::bootKernel(['environment' => 'no_errors']);

        self::assertFalse(self::getContainer()->has('ostrel.error.renderer'));
        self::assertFalse(self::getContainer()->has('ostrel.error.problem_normalizer'));

        $request = Request::create('/missing');
        $request->headers->set('Accept', 'application/json');
        $response = $kernel->handle($request, HttpKernelInterface::MAIN_REQUEST, true);

        $problem = json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($problem);

        // The Symfony format: its default type, no "about:blank" nor correlation identifier
        self::assertSame(404, $response->getStatusCode());
        self::assertSame('https://tools.ietf.org/html/rfc2616#section-10', $problem['type'] ?? null);
        self::assertArrayNotHasKey('instance', $problem);
    }

    public function testOpenApiCanBeDisabled(): void
    {
        self::bootKernel(['environment' => 'no_openapi']);

        self::assertFalse(self::getContainer()->has('ostrel.openapi.document'));
        self::assertFalse(self::getContainer()->has('ostrel.openapi.dump_command'));
    }

    public function testOpenApiWithoutProblemsKeepsTheErrorStatuses(): void
    {
        self::bootKernel(['environment' => 'openapi_without_errors']);
        $document = self::getContainer()->get('ostrel.openapi.document');
        self::assertInstanceOf(OpenApiDocument::class, $document);
        $json = $document->json();

        self::assertStringNotContainsString('#/components/schemas/Problem', $json);
        self::assertStringNotContainsString('"OutOfStock"', $json);
        self::assertStringContainsString('"406":{"description":"Not Acceptable"}', $json);
        self::assertStringContainsString('"409":{"description":"Conflict"}', $json);
    }
}
