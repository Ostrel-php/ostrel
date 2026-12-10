<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Routing;

use Ostrel\Routing\DtoRouteLoader;
use Ostrel\Tests\Fixtures\Dto\CreateBook;
use Ostrel\Tests\Fixtures\Handler\CreateBookHandler;
use Ostrel\Tests\Fixtures\Handler\ReplaceBookHandler;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Controller\ControllerResolverInterface;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouterInterface;

final class DtoRouteLoaderTest extends KernelTestCase
{
    public function testRouteDeclaredOnADtoTargetsItsHandler(): void
    {
        $route = self::route('dto_book_create');

        self::assertSame('/dto/books', $route->getPath());
        self::assertSame(['POST'], $route->getMethods());
        self::assertSame(CreateBookHandler::class, $route->getDefault('_controller'));
    }

    public function testDtoCanDeclareSeveralRoutes(): void
    {
        $route = self::route('ostrel_tests_fixtures_handler_replacebookhandler__invoke');

        self::assertSame('/dto/books/{id}', $route->getPath());
        self::assertSame(['PUT'], $route->getMethods());
        self::assertSame('\d+', $route->getRequirement('id'));
        self::assertSame(ReplaceBookHandler::class, $route->getDefault('_controller'));
    }

    public function testLoaderOnlySupportsItsResource(): void
    {
        $loader = new DtoRouteLoader();

        self::assertTrue($loader->supports(DtoRouteLoader::RESOURCE));
        self::assertFalse($loader->supports(CreateBook::class, 'attribute'));
    }

    public function testDtoIsNotAService(): void
    {
        self::assertFalse(self::getContainer()->has(CreateBook::class));
    }

    public function testHandlerIsResolvedAsAController(): void
    {
        $resolver = self::getContainer()->get('controller_resolver');
        self::assertInstanceOf(ControllerResolverInterface::class, $resolver);

        $controller = $resolver->getController(new Request(attributes: ['_controller' => CreateBookHandler::class]));

        self::assertInstanceOf(CreateBookHandler::class, $controller);
    }

    public function testRequestIsMappedToTheDtoAndHandled(): void
    {
        $response = self::handle(Request::create('/dto/books', 'POST', server: ['CONTENT_TYPE' => 'application/json'], content: '{"title":"Dune"}'));

        self::assertSame(201, $response->getStatusCode());
        self::assertSame('{"title":"Dune"}', $response->getContent());
    }

    public function testPathParameterIsPassedToTheHandler(): void
    {
        $response = self::handle(Request::create('/dto/books/12', 'PUT', server: ['CONTENT_TYPE' => 'application/json'], content: '{"title":"Dune"}'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('12 Dune', $response->getContent());
    }

    private static function handle(Request $request): Response
    {
        $kernel = self::bootKernel();
        $request->headers->remove('Accept');

        return $kernel->handle($request, HttpKernelInterface::MAIN_REQUEST, false);
    }

    private static function route(string $name): Route
    {
        $router = self::getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);

        $route = $router->getRouteCollection()->get($name);
        self::assertNotNull($route, \sprintf('Route "%s" is not loaded.', $name));

        return $route;
    }
}
