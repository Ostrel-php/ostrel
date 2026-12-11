<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Attribute;

use Ostrel\Attribute\Delete;
use Ostrel\Attribute\Get;
use Ostrel\Attribute\GetList;
use Ostrel\Attribute\HttpMethodRoute;
use Ostrel\Attribute\Patch;
use Ostrel\Attribute\Post;
use Ostrel\Attribute\Put;
use Ostrel\Tests\Fixtures\Controller\BookController;
use Ostrel\Tests\Fixtures\Controller\PingController;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Route as RoutingRoute;
use Symfony\Component\Routing\RouterInterface;

final class HttpMethodRouteTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{HttpMethodRoute, string}>
     */
    public static function attributeProvider(): iterable
    {
        yield 'Get' => [new Get('/'), 'GET'];
        yield 'GetList' => [new GetList('/'), 'GET'];
        yield 'Post' => [new Post('/'), 'POST'];
        yield 'Put' => [new Put('/'), 'PUT'];
        yield 'Patch' => [new Patch('/'), 'PATCH'];
        yield 'Delete' => [new Delete('/'), 'DELETE'];
    }

    #[DataProvider('attributeProvider')]
    public function testAttributeFixesItsHttpMethod(HttpMethodRoute $attribute, string $method): void
    {
        self::assertSame([$method], $attribute->methods);
    }

    public function testOptionsAreForwardedToTheSymfonyRoute(): void
    {
        $attribute = new Get(
            path: '/books/{id}',
            name: 'book_show',
            requirements: ['id' => '\d+'],
            schemes: 'https',
            priority: 10,
            format: 'json',
            stateless: true,
            env: 'test',
            alias: 'book_show_alias',
        );

        self::assertSame('/books/{id}', $attribute->path);
        self::assertSame('book_show', $attribute->name);
        self::assertSame(['id' => '\d+'], $attribute->requirements);
        self::assertSame(['https'], $attribute->schemes);
        self::assertSame(10, $attribute->priority);
        self::assertSame(['_format' => 'json', '_stateless' => true, '_ostrel_status' => null], $attribute->defaults);
        self::assertSame(['test'], $attribute->envs);
        self::assertSame(['book_show_alias'], $attribute->aliases);
    }

    /**
     * Detects a parameter added to or changed in Route::__construct() by a Symfony release.
     * HttpMethodRoute adds $handler (ADR 0008) and $status (ADR 0009) at the end.
     */
    public function testConstructorMirrorsTheSymfonyRouteConstructor(): void
    {
        $expected = array_values(array_filter(
            self::describeParameters(Route::class),
            static fn (string $parameter): bool => !str_starts_with($parameter, 'methods:'),
        ));
        $expected[] = 'handler: ?string = NULL';
        $expected[] = 'status: ?int = NULL';

        self::assertSame($expected, self::describeParameters(HttpMethodRoute::class));
    }

    public function testGetListConstructorMirrorsTheHttpMethodRouteConstructor(): void
    {
        $expected = self::describeParameters(HttpMethodRoute::class);
        $expected[] = 'pagination: string|bool = true';
        $expected[] = 'itemsPerPage: ?int = NULL';
        $expected[] = "sortable: array = array (\n)";
        $expected[] = 'defaultSort: ?string = NULL';

        self::assertSame($expected, self::describeParameters(GetList::class));
    }

    public function testGetListStoresItsSettingsInTheRouteDefaults(): void
    {
        $attribute = new GetList('/books', status: 206, pagination: false, itemsPerPage: 5, sortable: ['title'], defaultSort: '-title');

        self::assertSame(206, $attribute->defaults[HttpMethodRoute::STATUS_DEFAULT]);
        self::assertSame(['pagination' => false, 'itemsPerPage' => 5, 'sortable' => ['title'], 'defaultSort' => '-title'], $attribute->defaults[GetList::LIST_DEFAULT]);
    }

    /**
     * @return iterable<string, array{list<string>, string|null, string}>
     */
    public static function invalidSortSettingsProvider(): iterable
    {
        yield 'field starting with a minus' => [['-title'], null, 'must not be empty, start with "-" or contain ","'];
        yield 'field with a comma' => [['title,year'], null, 'must not be empty, start with "-" or contain ","'];
        yield 'empty field' => [[''], null, 'must not be empty'];
        yield 'default sort on another field' => [['title'], 'year', 'must only use its sortable fields'];
        yield 'default sort without sortable fields' => [[], 'title', 'must only use its sortable fields'];
    }

    /**
     * @param list<string> $sortable
     */
    #[DataProvider('invalidSortSettingsProvider')]
    public function testGetListRejectsInvalidSortSettings(array $sortable, ?string $defaultSort, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        new GetList('/books', sortable: $sortable, defaultSort: $defaultSort);
    }

    public function testGetListRejectsANonPositivePageSize(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new GetList('/books', itemsPerPage: 0);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function routeProvider(): iterable
    {
        yield 'list' => ['book_list', '/books', 'GET'];
        yield 'show' => ['book_show', '/books/{id}', 'GET'];
        yield 'create' => ['book_create', '/books', 'POST'];
        yield 'replace' => ['book_replace', '/books/{id}', 'PUT'];
        yield 'update' => ['book_update', '/books/{id}', 'PATCH'];
        yield 'delete' => ['book_delete', '/books/{id}', 'DELETE'];
        yield 'repeated attribute, first' => ['book_search', '/books/search', 'GET'];
        yield 'repeated attribute, second' => ['book_search_post', '/books/search', 'POST'];
        yield 'invokable controller' => ['ping', '/ping', 'GET'];
    }

    #[DataProvider('routeProvider')]
    public function testRouteIsLoadedFromTheControllerAttributes(string $name, string $path, string $method): void
    {
        $route = self::route($name);

        self::assertSame($path, $route->getPath());
        self::assertSame([$method], $route->getMethods());
    }

    public function testRouteKeepsItsRequirements(): void
    {
        self::assertSame('\d+', self::route('book_show')->getRequirement('id'));
    }

    public function testRouteTargetsTheControllerMethod(): void
    {
        self::assertSame(BookController::class.'::show', self::route('book_show')->getDefault('_controller'));
        self::assertSame(PingController::class, self::route('ping')->getDefault('_controller'));
    }

    public function testSymfonyRouteCanBeMixedWithOstrelAttributes(): void
    {
        self::assertSame(['GET', 'HEAD'], self::route('book_cover')->getMethods());
    }

    public function testUnnamedRouteGetsTheDefaultSymfonyName(): void
    {
        $routes = self::router()->getRouteCollection();
        $alias = $routes->getAlias(BookController::class.'::featured');

        self::assertNotNull($alias);
        self::assertSame(['GET'], self::route($alias->getId())->getMethods());
        self::assertSame('/books/featured', self::route($alias->getId())->getPath());
    }

    /**
     * @param class-string $class
     *
     * @return list<string>
     */
    private static function describeParameters(string $class): array
    {
        $constructor = new \ReflectionMethod($class, '__construct');

        return array_map(
            static fn (\ReflectionParameter $parameter): string => \sprintf(
                '%s: %s = %s',
                $parameter->getName(),
                (string) $parameter->getType(),
                var_export($parameter->getDefaultValue(), true),
            ),
            $constructor->getParameters(),
        );
    }

    private static function route(string $name): RoutingRoute
    {
        $route = self::router()->getRouteCollection()->get($name);
        self::assertNotNull($route, \sprintf('Route "%s" is not loaded.', $name));

        return $route;
    }

    private static function router(): RouterInterface
    {
        $router = self::getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);

        return $router;
    }
}
