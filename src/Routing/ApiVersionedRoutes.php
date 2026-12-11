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
use Symfony\Component\Routing\Route as RoutingRoute;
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

        // Every versioned name gets the suffix of its version: routes of several versions never replace each other
        foreach ($versions as $version) {
            foreach ($added->all() as $name => $route) {
                $versioned = clone $route;
                $versioned->setPath(ApiVersioning::prefix($this->apiVersionPrefix, $version).$route->getPath());
                $versioned->setDefault(ApiVersioning::VERSION_DEFAULT, $version);
                $canonical = $route->getDefault('_canonical_route');
                if (\is_string($canonical)) {
                    $versioned->setDefault('_canonical_route', ApiVersioning::routeName($canonical, $version));
                }
                $collection->add(self::versionedName($name, $route, $version), $versioned, $added->getPriority($name) ?? 0);
            }

            foreach ($added->getAliases() as $name => $alias) {
                $target = $added->get($alias->getId());
                $versionedAlias = null !== $target
                    ? $collection->addAlias(self::versionedName($name, $target, $version), self::versionedName($alias->getId(), $target, $version))
                    : $collection->addAlias(ApiVersioning::routeName($name, $version), ApiVersioning::routeName($alias->getId(), $version));
                if ($alias->isDeprecated()) {
                    /** @var array{package: string, version: string, message: string} $deprecation */
                    $deprecation = $alias->getDeprecation('%alias_id%');
                    $versionedAlias->setDeprecated($deprecation['package'], $deprecation['version'], $deprecation['message']);
                }
            }
        }
    }

    /**
     * The name of a route, or of an alias of it, in a version: "books_show_v2", or "books_show_v2.fr" for a localized route.
     */
    private static function versionedName(string $name, RoutingRoute $route, string $version): string
    {
        $locale = $route->getDefault('_locale');
        if (\is_string($route->getDefault('_canonical_route')) && \is_string($locale) && str_ends_with($name, '.'.$locale)) {
            return ApiVersioning::routeName(substr($name, 0, -\strlen('.'.$locale)), $version).'.'.$locale;
        }

        return ApiVersioning::routeName($name, $version);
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
