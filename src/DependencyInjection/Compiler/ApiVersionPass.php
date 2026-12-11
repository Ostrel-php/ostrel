<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\DependencyInjection\Compiler;

use Ostrel\Routing\AttributeRouteLoader;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Routing\Loader\AttributeRouteControllerLoader;

/**
 * Replaces the attribute route loader of Symfony with one applying #[ApiVersion] (ADR 0023).
 *
 * @internal
 */
final class ApiVersionPass implements CompilerPassInterface
{
    /**
     * Container parameter holding the path prefix of a version.
     */
    public const string PREFIX_PARAMETER = 'ostrel.versioning.prefix';

    private const string LOADER_ID = 'routing.loader.attribute';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasParameter(self::PREFIX_PARAMETER) || !$container->hasDefinition(self::LOADER_ID)) {
            return;
        }

        $loader = $container->getDefinition(self::LOADER_ID);
        // A loader replaced by the application is left alone
        if (AttributeRouteControllerLoader::class !== $container->getParameterBag()->resolveValue($loader->getClass())) {
            return;
        }

        $loader->setClass(AttributeRouteLoader::class)
            ->setArgument('$apiVersionPrefix', '%'.self::PREFIX_PARAMETER.'%');
    }
}
