<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Routing;

use Ostrel\Attribute\ApiVersion;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * Applies #[ApiVersion] to the routes of an attribute route loader (ADR 0023).
 *
 * @internal
 */
trait ApiVersionedRoutes
{
    /**
     * @param Route                    $attr
     * @param array<string, mixed>     $globals
     * @param \ReflectionClass<object> $class
     */
    protected function addRoute(RouteCollection $collection, object $attr, array $globals, \ReflectionClass $class, \ReflectionMethod $method): void
    {
        $this->addRouteInVersions($collection, $attr, $globals, $class, $method, $this->apiVersions($class, $method));
    }

    /**
     * Adds the route once per version, under the prefix of the version; as is without version.
     *
     * @param array<string, mixed>     $globals
     * @param \ReflectionClass<object> $class
     * @param list<string>             $versions
     */
    protected function addRouteInVersions(RouteCollection $collection, Route $attr, array $globals, \ReflectionClass $class, \ReflectionMethod $method, array $versions): void
    {
        if ([] === $versions) {
            parent::addRoute($collection, $attr, $globals, $class, $method);

            return;
        }

        $added = new RouteCollection();
        parent::addRoute($added, $attr, $globals, $class, $method);

        foreach ($versions as $version) {
            foreach ($added->all() as $name => $route) {
                $versioned = clone $route;
                $versioned->setPath(ApiVersioning::prefix($this->apiVersionPrefix, $version).$route->getPath());
                $versioned->setDefault(ApiVersioning::VERSION_DEFAULT, $version);
                // Each version of a route shared by several versions needs its own name
                $collection->add(1 < \count($versions) ? $name.'_v'.$version : $name, $versioned, $added->getPriority($name) ?? 0);
            }
        }
        if (1 === \count($versions)) {
            foreach ($added->getAliases() as $name => $alias) {
                $collection->addAlias($name, $alias->getId());
            }
        }
    }

    /**
     * The versions of a route: those of the method, else those of the class.
     *
     * @param \ReflectionClass<object> $class
     *
     * @return list<string>
     */
    protected function apiVersions(\ReflectionClass $class, \ReflectionMethod $method): array
    {
        $attribute = $method->getAttributes(ApiVersion::class)[0] ?? $class->getAttributes(ApiVersion::class)[0] ?? null;

        return null !== $attribute ? $attribute->newInstance()->versions : [];
    }
}
