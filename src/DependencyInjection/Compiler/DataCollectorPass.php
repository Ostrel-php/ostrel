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
 * Removes the data collector when the profiler is not enabled (ADR 0016).
 *
 * @internal
 */
final class DataCollectorPass implements CompilerPassInterface
{
    public const string COLLECTOR_ID = 'ostrel.profiler.data_collector';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition('profiler')) {
            $container->removeDefinition(self::COLLECTOR_ID);
        }
    }
}
