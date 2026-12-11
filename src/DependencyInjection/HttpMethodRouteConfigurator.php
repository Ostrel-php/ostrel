<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\DependencyInjection;

use Ostrel\Attribute\GetList;
use Ostrel\Attribute\HttpMethodRoute;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\Exception\LogicException;

/**
 * Autoconfiguration of the Ostrel HTTP method attributes.
 *
 * Registered for HttpMethodRoute, it takes precedence over the Symfony
 * configurator registered for Route, so that a DTO carrying a route is
 * excluded from the container instead of being tagged as a controller.
 *
 * @internal
 */
final readonly class HttpMethodRouteConfigurator
{
    public const string DTO_ROUTE_TAG = 'ostrel.dto_route';

    /**
     * @param bool $viewEnabled Whether "ostrel.view" is enabled (ADR 0015)
     */
    public function __construct(
        private bool $viewEnabled = true,
    ) {
    }

    /**
     * @param \ReflectionClass<object>|\ReflectionMethod $reflector
     */
    public function __invoke(ChildDefinition $definition, HttpMethodRoute $attribute, \ReflectionClass|\ReflectionMethod $reflector): void
    {
        if (!$this->viewEnabled && ($attribute instanceof GetList || null !== $attribute->status)) {
            $location = $reflector instanceof \ReflectionMethod ? \sprintf('%s::%s()', $reflector->class, $reflector->name) : $reflector->name;

            throw new LogicException(\sprintf('The route of "%s" uses %s, which requires the view layer: enable "ostrel.view".', $location, $attribute instanceof GetList ? '#[GetList]' : 'the "status" argument'));
        }

        if (null === $attribute->handler) {
            // Same tags as the Symfony configurator for Route
            $definition->addTag('controller.service_arguments')->addTag('routing.controller');

            return;
        }

        if ($reflector instanceof \ReflectionMethod) {
            throw new LogicException(\sprintf('The "handler" argument of "%s" is only allowed on an input DTO class, not on the method "%s::%s()".', $attribute::class, $reflector->class, $reflector->name));
        }

        // A resource tag also excludes the DTO from the services
        if (!$definition->hasTag(self::DTO_ROUTE_TAG)) {
            $definition->addResourceTag(self::DTO_ROUTE_TAG);
        }
    }
}
