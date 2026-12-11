<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\DependencyInjection\Compiler;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Passes the "framework.exceptions" configuration to the Ostrel exception
 * listener, so that it takes precedence over #[Problem] status codes, and
 * to the OpenAPI document factory and the data collector, which describe them.
 *
 * @internal
 */
final class ExceptionMappingPass implements CompilerPassInterface
{
    public const string LISTENER_ID = 'ostrel.error.exception_listener';

    public const string OPENAPI_FACTORY_ID = 'ostrel.openapi.document_factory';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition('exception_listener')) {
            return;
        }

        $mapping = $container->getDefinition('exception_listener')->getArguments()[3] ?? [];
        $mapping = \is_array($mapping) ? $mapping : [];

        foreach ([self::LISTENER_ID => 2, self::OPENAPI_FACTORY_ID => 7, DataCollectorPass::COLLECTOR_ID => 3] as $id => $index) {
            if ($container->hasDefinition($id)) {
                $container->getDefinition($id)->setArgument($index, $mapping);
            }
        }
    }
}
