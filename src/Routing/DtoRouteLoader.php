<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Routing;

use Ostrel\Attribute\HttpMethodRoute;
use Symfony\Component\Config\Resource\ReflectionClassResource;
use Symfony\Component\Routing\Loader\AttributeRouteControllerLoader;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * Loads the routes declared on input DTOs (ADR 0008).
 *
 * Each route targets its handler, built exactly like a route declared on
 * an invokable controller. Import it with the "ostrel.dto_routes" resource.
 *
 * @internal
 */
final class DtoRouteLoader extends AttributeRouteControllerLoader
{
    use ApiVersionedRoutes;

    public const string RESOURCE = 'ostrel.dto_routes';

    /**
     * Service serving the OpenAPI document.
     */
    public const string OPENAPI_CONTROLLER = 'ostrel.openapi.controller';

    /**
     * @param list<class-string> $dtoClasses
     * @param string|null        $openApiPath Path serving the OpenAPI document, null when it is not served (ADR 0014)
     */
    public function __construct(
        private readonly array $dtoClasses = [],
        ?string $env = null,
        private readonly string $apiVersionPrefix = ApiVersioning::DEFAULT_PREFIX,
        private readonly ?string $openApiPath = null,
    ) {
        parent::__construct($env);
    }

    public function supports(mixed $resource, ?string $type = null): bool
    {
        return self::RESOURCE === $resource;
    }

    public function load(mixed $class, ?string $type = null): RouteCollection
    {
        $collection = new RouteCollection();
        // Default route names are numbered per handler, like per controller method
        $routeIndexes = [];

        foreach ($this->dtoClasses as $dtoClass) {
            $dto = new \ReflectionClass($dtoClass);
            $collection->addResource(new ReflectionClassResource($dto));

            foreach ($dto->getAttributes(HttpMethodRoute::class, \ReflectionAttribute::IS_INSTANCEOF) as $attribute) {
                $route = $attribute->newInstance();
                if (null === $route->handler) {
                    continue;
                }

                $handler = new \ReflectionClass($route->handler);
                $collection->addResource(new ReflectionClassResource($handler));

                $route->defaults[HttpMethodRoute::DTO_DEFAULT] = $dto->name;

                $this->defaultRouteIndex = $routeIndexes[$handler->name] ?? 0;
                // The handler declares no route (checked at compilation): its globals are the defaults. The DTO carries #[ApiVersion]
                $this->addRouteInVersions($collection, $route, $this->getGlobals($handler), $handler, $handler->getMethod('__invoke'), $this->apiVersions($dto, $handler->getMethod('__invoke')));
                $routeIndexes[$handler->name] = $this->defaultRouteIndex;
            }
        }

        // A route rather than a listener: Symfony Security protects it like any other
        if (null !== $this->openApiPath) {
            $collection->add('ostrel_openapi', new Route($this->openApiPath, ['_controller' => self::OPENAPI_CONTROLLER], methods: ['GET', 'HEAD']));
            $collection->add('ostrel_openapi_version', new Route($this->apiVersionPrefix.$this->openApiPath, ['_controller' => self::OPENAPI_CONTROLLER], ['version' => '[A-Za-z0-9._-]+'], methods: ['GET', 'HEAD']));
        }

        return $collection;
    }
}
