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
use Ostrel\Tests\Fixtures\Error\MappedProblem;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Bundle\WebProfilerBundle\WebProfilerBundle;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new OstrelBundle();
        if ('doctrine' === $this->environment) {
            yield new DoctrineBundle();
        }
        if ('security' === $this->environment) {
            yield new SecurityBundle();
        }
        if ($this->hasProfiler()) {
            yield new TwigBundle();
            yield new WebProfilerBundle();
        }
    }

    public function getCacheDir(): string
    {
        return $this->getProjectDir().'/var/cache/'.$this->environment;
    }

    public function getLogDir(): string
    {
        return $this->getProjectDir().'/var/log';
    }

    /**
     * The classes of the services, and whether they are reset between requests,
     * recorded before compilation removes the unused ones (ADR 0004).
     *
     * @return array<string, array{class: string|null, reset: bool}>
     */
    public function serviceDefinitions(): array
    {
        $this->initializeBundles();
        $container = $this->buildContainer();
        $definitions = new \ArrayObject();
        $container->addCompilerPass(new readonly class($definitions) implements CompilerPassInterface {
            /**
             * @param \ArrayObject<string, array{class: string|null, reset: bool}> $definitions
             */
            public function __construct(
                private \ArrayObject $definitions,
            ) {
            }

            public function process(ContainerBuilder $container): void
            {
                foreach ($container->getDefinitions() as $id => $definition) {
                    $class = $container->getParameterBag()->resolveValue($definition->getClass());
                    $this->definitions[$id] = ['class' => \is_string($class) ? $class : null, 'reset' => $definition->hasTag('kernel.reset')];
                }
            }
        }, PassConfig::TYPE_BEFORE_REMOVING);
        $container->compile();

        return $definitions->getArrayCopy();
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'exceptions' => [MappedProblem::class => ['status_code' => 418]],
        ]);

        if ($this->hasProfiler()) {
            $container->extension('framework', ['profiler' => ['collect' => true]]);
            $container->extension('web_profiler', ['toolbar' => true]);
        }

        if ('doctrine' === $this->environment) {
            $container->extension('doctrine', [
                // Set by DoctrineTestCase
                'dbal' => ['url' => '%env(OSTREL_TEST_DATABASE_URL)%', 'server_version' => '18'],
                'orm' => ['mappings' => [
                    'Tests' => ['type' => 'attribute', 'dir' => __DIR__.'/Doctrine', 'prefix' => 'Ostrel\Tests\Fixtures\Doctrine', 'is_bundle' => false],
                    'Xml' => ['type' => 'xml', 'dir' => __DIR__.'/XmlMapping', 'prefix' => 'Ostrel\Tests\Fixtures\XmlMapping', 'is_bundle' => false],
                ]],
            ]);
            $container->services()->set(BridgeServices::class)->autowire()->public();
        }

        // Environments used by the view layer tests
        match ($this->environment) {
            'json_only' => $container->extension('ostrel', ['view' => ['formats' => ['json']]]),
            'invalid_format' => $container->extension('ostrel', ['view' => ['formats' => ['jsonld']]]),
            'api_paths' => $container->extension('ostrel', ['errors' => ['paths' => ['^/view/']]]),
            'no_instance' => $container->extension('ostrel', ['errors' => ['instance' => 'none']]),
            'small_pages' => $container->extension('ostrel', ['pagination' => ['items_per_page' => 5, 'max_items_per_page' => 20]]),
            'unlimited_pages' => $container->extension('ostrel', ['pagination' => ['max_items_per_page' => false]]),
            'renamed_parameters' => $container->extension('ostrel', ['pagination' => ['page_parameter' => 'p', 'items_per_page_parameter' => 'size', 'cursor_parameter' => 'after'], 'sorting' => ['parameter' => 'order']]),
            'clashing_parameters' => $container->extension('ostrel', ['sorting' => ['parameter' => 'page']]),
            'invalid_pagination' => $container->extension('ostrel', ['pagination' => ['items_per_page' => 50, 'max_items_per_page' => 20]]),
            'invalid_openapi_path' => $container->extension('ostrel', ['openapi' => ['path' => 'openapi.json']]),
            'no_view', 'view_routes_without_view' => $container->extension('ostrel', ['view' => false, 'openapi' => false]),
            'openapi_without_view' => $container->extension('ostrel', ['view' => false]),
            'no_errors', 'profiler_no_errors' => $container->extension('ostrel', ['errors' => false]),
            'no_openapi' => $container->extension('ostrel', ['openapi' => ['enabled' => false]]),
            'openapi_without_errors' => $container->extension('ostrel', ['errors' => false, 'openapi' => ['info' => ['title' => 'Library']]]),
            'openapi' => $container->extension('ostrel', ['openapi' => ['path' => '/openapi.json', 'info' => ['title' => 'Library', 'version' => '2.1.0', 'description' => 'Books.']]]),
            'versioning', 'profiler_versioning' => $container->extension('ostrel', [
                'openapi' => ['path' => '/openapi.json'],
                'versioning' => ['deprecated' => [
                    '1' => ['since' => '2026-12-01', 'sunset' => '2027-06-30', 'link' => 'https://example.com/v2'],
                    '2026-01' => ['since' => '2026-06-01'],
                ]],
            ]),
            'versioning_prefix' => $container->extension('ostrel', ['versioning' => ['prefix' => '/api/{version}']]),
            default => null,
        };

        // Tests trigger errors on purpose: keep the output clean
        $container->services()->set('logger', NullLogger::class);

        if ('security' === $this->environment) {
            $container->extension('security', [
                'providers' => ['users' => ['memory' => ['users' => ['alice' => ['roles' => ['ROLE_USER']]]]]],
                'firewalls' => ['api' => [
                    'stateless' => true,
                    'provider' => 'users',
                    'entry_point' => 'ostrel.security.unauthorized_handler',
                    'access_token' => ['token_handler' => Security\TokenHandler::class, 'failure_handler' => 'ostrel.security.unauthorized_handler'],
                ]],
                // Checked by the firewall, before the format negotiation; #[IsGranted] comes after it
                'access_control' => [['path' => '^/(secured|openapi)', 'roles' => 'ROLE_USER']],
            ]);
            $container->extension('ostrel', ['openapi' => ['path' => '/openapi.json']]);
            $container->services()->set(Security\TokenHandler::class);
        }

        if ($this->isVersioning()) {
            $container->services()
                ->defaults()->autowire()->autoconfigure()
                ->load('Ostrel\\Tests\\Fixtures\\Versioning\\', __DIR__.'/Versioning/');
        }

        // Without the view layer, the DTO routes using "status" or #[GetList] are rejected
        if ('no_view' !== $this->environment && !$this->isVersioning()) {
            $container->services()
                ->defaults()->autowire()->autoconfigure()
                ->load('Ostrel\\Tests\\Fixtures\\Dto\\', __DIR__.'/Dto/')
                ->load('Ostrel\\Tests\\Fixtures\\Handler\\', __DIR__.'/Handler/');
        }

        if (str_starts_with($this->environment, 'openapi')) {
            $container->services()->set(OpenApi\SecurityProcessor::class)->autoconfigure();
        }
    }

    private function isVersioning(): bool
    {
        return str_contains($this->environment, 'versioning');
    }

    private function hasProfiler(): bool
    {
        return str_starts_with($this->environment, 'profiler');
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        if ($this->hasProfiler()) {
            $routes->import('@WebProfilerBundle/Resources/config/routing/wdt.php')->prefix('/_wdt');
            $routes->import('@WebProfilerBundle/Resources/config/routing/profiler.php')->prefix('/_profiler');
        }

        if ('doctrine' === $this->environment) {
            $routes->import(__DIR__.'/DoctrineController/', 'attribute');
        }

        if ('security' === $this->environment) {
            $routes->import(__DIR__.'/Security/SecuredController.php', 'attribute');
        }

        if ($this->isVersioning()) {
            $routes->import(__DIR__.'/Versioning/', 'attribute');
            $routes->import(DtoRouteLoader::RESOURCE);

            return;
        }

        // The OpenAPI tests describe their own controllers
        $routes->import(__DIR__.match (true) {
            'openapi_unknown_status' === $this->environment => '/OpenApi/UnknownStatusController.php',
            'openapi_duplicate' === $this->environment => '/OpenApi/DuplicateController.php',
            str_starts_with($this->environment, 'openapi') => '/OpenApi/LibraryController.php',
            default => '/Controller/',
        }, 'attribute');
        if ('no_view' !== $this->environment) {
            $routes->import(DtoRouteLoader::RESOURCE);
        }
    }
}
