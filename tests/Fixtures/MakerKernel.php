<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Fixtures;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Ostrel\OstrelBundle;
use Ostrel\Routing\DtoRouteLoader;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\MakerBundle\MakerBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * A temporary application in which the maker commands write code (ADR 0017).
 */
final class MakerKernel extends Kernel
{
    use MicroKernelTrait;

    public function __construct(
        string $environment,
        private readonly string $directory,
        private readonly string $namespace,
    ) {
        parent::__construct($environment, true);
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new OstrelBundle();
        yield new MakerBundle();
        if (null !== $this->databaseUrl()) {
            yield new DoctrineBundle();
        }
    }

    public function getProjectDir(): string
    {
        return $this->directory;
    }

    public function getCacheDir(): string
    {
        return $this->directory.'/var/cache/'.$this->environment;
    }

    public function getLogDir(): string
    {
        return $this->directory.'/var/log';
    }

    /**
     * The database of the test, written by MakeCrudTest.
     */
    private function databaseUrl(): ?string
    {
        $file = $this->directory.'/database-url';

        return is_file($file) ? (string) file_get_contents($file) : null;
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', ['secret' => 'test', 'test' => true]);
        $container->extension('maker', ['root_namespace' => $this->namespace]);

        if (null !== $url = $this->databaseUrl()) {
            $container->extension('doctrine', [
                'dbal' => ['url' => $url],
                'orm' => ['mappings' => ['App' => ['type' => 'attribute', 'dir' => $this->directory.'/src/Entity', 'prefix' => $this->namespace.'\Entity', 'is_bundle' => false]]],
            ]);
        }

        $container->services()->set('logger', NullLogger::class);
        $container->services()
            ->defaults()->autowire()->autoconfigure()
            ->load($this->namespace.'\\', $this->directory.'/src/');
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import($this->directory.'/src/Controller/', 'attribute');
        $routes->import(DtoRouteLoader::RESOURCE);
    }
}
