<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Monolog\LogRecord;
use Ostrel\Attribute\HttpMethodRoute;
use Ostrel\Bridge\Doctrine\ArgumentResolver\EntityValueResolver;
use Ostrel\Bridge\Doctrine\QueryFilter;
use Ostrel\Bridge\Doctrine\QueryPaginator;
use Ostrel\DependencyInjection\Compiler\ApiVersionPass;
use Ostrel\DependencyInjection\Compiler\DataCollectorPass;
use Ostrel\DependencyInjection\Compiler\DtoRoutePass;
use Ostrel\DependencyInjection\Compiler\ExceptionMappingPass;
use Ostrel\DependencyInjection\Compiler\PartialUpdatePass;
use Ostrel\DependencyInjection\Compiler\ReservedParametersPass;
use Ostrel\DependencyInjection\HttpMethodRouteConfigurator;
use Ostrel\Error\EventListener\ProblemExceptionListener;
use Ostrel\Error\Monolog\ProblemInstanceProcessor;
use Ostrel\Error\ProblemErrorRenderer;
use Ostrel\Error\ProblemInstances;
use Ostrel\Error\ProblemScope;
use Ostrel\Error\Serializer\ProblemNormalizer;
use Ostrel\Maker\ClassFields;
use Ostrel\Maker\CrudGenerator;
use Ostrel\Maker\DtoGenerator;
use Ostrel\Maker\FieldProvider;
use Ostrel\Maker\MakeController;
use Ostrel\Maker\MakeCrud;
use Ostrel\Maker\MakeDto;
use Ostrel\Maker\MakeFilter;
use Ostrel\Maker\MakeHandler;
use Ostrel\OpenApi\CacheWarmer\OpenApiCacheWarmer;
use Ostrel\OpenApi\Command\DumpOpenApiCommand;
use Ostrel\OpenApi\Controller\OpenApiController;
use Ostrel\OpenApi\DocumentFactory;
use Ostrel\OpenApi\OpenApiDocument;
use Ostrel\OpenApi\OpenApiProcessorInterface;
use Ostrel\Pagination\ArgumentResolver\PaginationValueResolver;
use Ostrel\Pagination\CollectionRepresentation;
use Ostrel\Pagination\PaginationSettings;
use Ostrel\Profiler\OstrelDataCollector;
use Ostrel\Routing\ApiVersioning;
use Ostrel\Routing\DtoRouteLoader;
use Ostrel\Routing\EventListener\ApiDeprecationListener;
use Ostrel\Security\UnauthorizedHandler;
use Ostrel\Sorting\ArgumentResolver\SortValueResolver;
use Ostrel\Sorting\EventListener\UnsortableRouteListener;
use Ostrel\View\EntityDetector;
use Ostrel\View\EventListener\FormatNegotiationListener;
use Ostrel\View\EventListener\ViewListener;
use Ostrel\View\FormatNegotiator;
use Ostrel\View\Serializer\EntityGuardNormalizer;
use Symfony\Bundle\MakerBundle\MakerBundle;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

use function Symfony\Component\DependencyInjection\Loader\Configurator\abstract_arg;
use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

final class OstrelBundle extends AbstractBundle
{
    /**
     * Formats implemented by the view layer (ADR 0009).
     */
    public const array SUPPORTED_FORMATS = ['json', 'xml'];

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->validate()
                ->ifTrue(static fn (array $config): bool => 4 !== \count(array_unique(self::reservedParameters($config))))
                ->thenInvalid('The pagination and sorting query parameters must have different names.')
            ->end()
            ->validate()
                ->ifTrue(static fn (array $config): bool => self::enabled($config, 'openapi') && !self::enabled($config, 'view'))
                ->thenInvalid('The OpenAPI document describes the responses of the view layer: disable "ostrel.openapi" too, or enable "ostrel.view".')
            ->end()
            ->children()
                ->arrayNode('view')
                    ->info('Implicit serialization, content negotiation and "status" argument of the Ostrel routes.')
                    ->canBeDisabled()
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('formats')
                            ->info('Response formats negotiated from the Accept header, by order of preference.')
                            ->requiresAtLeastOneElement()
                            ->defaultValue(self::SUPPORTED_FORMATS)
                            ->scalarPrototype()
                                ->validate()
                                    ->ifNotInArray(self::SUPPORTED_FORMATS)
                                    ->thenInvalid('Unsupported format %s. Supported formats: '.implode(', ', self::SUPPORTED_FORMATS).'.')
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('pagination')
                    ->addDefaultsIfNotSet()
                    ->validate()
                        ->ifTrue(static fn (array $pagination): bool => \is_int($pagination['max_items_per_page']) && $pagination['items_per_page'] > $pagination['max_items_per_page'])
                        ->thenInvalid('The default page size cannot exceed the maximum page size.')
                    ->end()
                    ->children()
                        ->integerNode('items_per_page')
                            ->info('Page size when neither the client nor the route asks for one.')
                            ->min(1)
                            ->defaultValue(30)
                        ->end()
                        ->scalarNode('max_items_per_page')
                            ->info('Largest page size a client may ask for; false removes the limit.')
                            ->defaultValue(500)
                            ->validate()
                                ->ifTrue(static fn (mixed $max): bool => false !== $max && (!\is_int($max) || $max < 1))
                                ->thenInvalid('The maximum page size must be a positive integer or false, %s given.')
                            ->end()
                        ->end()
                        ->scalarNode('page_parameter')
                            ->info('Query parameter holding the page number.')
                            ->cannotBeEmpty()
                            ->defaultValue('page')
                        ->end()
                        ->scalarNode('items_per_page_parameter')
                            ->info('Query parameter holding the page size.')
                            ->cannotBeEmpty()
                            ->defaultValue('itemsPerPage')
                        ->end()
                        ->scalarNode('cursor_parameter')
                            ->info('Query parameter holding the cursor, on cursor routes.')
                            ->cannotBeEmpty()
                            ->defaultValue('cursor')
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('sorting')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('parameter')
                            ->info('Query parameter holding the sort order, such as "-publishedAt,title".')
                            ->cannotBeEmpty()
                            ->defaultValue('sort')
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('versioning')
                    ->info('API versions, enabled by #[ApiVersion] (ADR 0023).')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('prefix')
                            ->info('Path prefix of the routes of a version.')
                            ->defaultValue(ApiVersioning::DEFAULT_PREFIX)
                            ->validate()
                                ->ifTrue(static fn (mixed $prefix): bool => !\is_string($prefix) || 1 !== preg_match('#^/[^{}]*\{version\}[^{}]*$#', $prefix) || str_ends_with($prefix, '/'))
                                ->thenInvalid('The version prefix must start with "/", hold "{version}" once and not end with "/", %s given.')
                            ->end()
                        ->end()
                        ->arrayNode('deprecated')
                            ->info('Deprecated versions: their responses get the Deprecation and Sunset headers.')
                            ->useAttributeAsKey('version')
                            // Versions such as "2026-01" keep their dash
                            ->normalizeKeys(false)
                            ->arrayPrototype()
                                ->children()
                                    ->scalarNode('since')
                                        ->info('Date of the deprecation, such as "2026-12-01".')
                                        ->isRequired()
                                        ->cannotBeEmpty()
                                        ->validate()
                                            ->ifTrue(static fn (mixed $date): bool => !self::isDate($date))
                                            ->thenInvalid('Invalid date %s.')
                                        ->end()
                                    ->end()
                                    ->scalarNode('sunset')
                                        ->info('Date after which the version may stop answering.')
                                        ->defaultNull()
                                        ->validate()
                                            ->ifTrue(static fn (mixed $date): bool => !self::isDate($date))
                                            ->thenInvalid('Invalid date %s.')
                                        ->end()
                                    ->end()
                                    ->scalarNode('link')
                                        ->info('Page describing the deprecation and the migration.')
                                        ->defaultNull()
                                    ->end()
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('errors')
                    ->info('RFC 9457 problem details, #[Problem] and correlation identifier.')
                    ->canBeDisabled()
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('paths')
                            ->info('Regular expressions matched against the request path to restrict problem responses. Every request when empty.')
                            ->defaultValue([])
                            ->scalarPrototype()
                                ->validate()
                                    ->ifTrue(static fn (mixed $path): bool => !\is_string($path) || false === @preg_match('{'.$path.'}', ''))
                                    ->thenInvalid('Invalid regular expression %s.')
                                ->end()
                            ->end()
                        ->end()
                        ->enumNode('instance')
                            ->info('Fills the "instance" member with a correlation identifier when the exception does not provide one.')
                            ->values(['uuid', 'none'])
                            ->defaultValue('uuid')
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('openapi')
                    ->info('OpenAPI document generated at cache warmup, dump command and route.')
                    ->canBeDisabled()
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')
                            ->info('Path serving the OpenAPI document, such as "/openapi.json". Not served when null.')
                            ->defaultNull()
                            ->validate()
                                ->ifTrue(static fn (mixed $path): bool => null !== $path && (!\is_string($path) || !str_starts_with($path, '/')))
                                ->thenInvalid('The OpenAPI path must start with "/", %s given.')
                            ->end()
                        ->end()
                        ->arrayNode('info')
                            ->info('The OpenAPI "info" object.')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->scalarNode('title')->cannotBeEmpty()->defaultValue('API')->end()
                                ->scalarNode('version')->cannotBeEmpty()->defaultValue('1.0.0')->end()
                                ->scalarNode('description')->defaultNull()->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    public function build(ContainerBuilder $container): void
    {
        // After autoconfiguration (100), before the controller argument locators (0)
        $container->addCompilerPass(new DtoRoutePass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 10);
        $container->addCompilerPass(new ExceptionMappingPass());
        // Before the collectors are added to the profiler (0)
        $container->addCompilerPass(new DataCollectorPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 5);
        // After the DTO routes are collected
        $container->addCompilerPass(new ReservedParametersPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 5);
        $container->addCompilerPass(new PartialUpdatePass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 5);
        $container->addCompilerPass(new ApiVersionPass());
    }

    /**
     * @param array{
     *     view: array{enabled: bool, formats: non-empty-list<string>},
     *     pagination: array{items_per_page: int, max_items_per_page: int|false, page_parameter: string, items_per_page_parameter: string, cursor_parameter: string},
     *     sorting: array{parameter: string},
     *     versioning: array{prefix: string, deprecated: array<string, array{since: string, sunset: string|null, link: string|null}>},
     *     errors: array{enabled: bool, paths: list<string>, instance: 'uuid'|'none'},
     *     openapi: array{enabled: bool, path: string|null, info: array{title: string, version: string, description: string|null}},
     * } $config
     */
    public function loadExtension(array $config, ContainerConfigurator $configurator, ContainerBuilder $container): void
    {
        $container->registerAttributeForAutoconfiguration(HttpMethodRoute::class, new HttpMethodRouteConfigurator($config['view']['enabled']));

        $services = $configurator->services();

        $services->set(DtoRoutePass::LOADER_ID, DtoRouteLoader::class)
            ->args([
                abstract_arg('input DTO classes declaring routes'),
                param('kernel.environment'),
                $config['versioning']['prefix'],
                $config['openapi']['enabled'] ? $config['openapi']['path'] : null,
            ])
            ->tag('routing.loader');

        $container->setParameter(ApiVersionPass::PREFIX_PARAMETER, $config['versioning']['prefix']);

        // Optional integration with Symfony Security (ADR 0024)
        if (interface_exists(AuthenticationEntryPointInterface::class)) {
            $services->set('ostrel.security.unauthorized_handler', UnauthorizedHandler::class)
                ->alias(UnauthorizedHandler::class, 'ostrel.security.unauthorized_handler');
        }
        if ([] !== $config['versioning']['deprecated']) {
            $services->set('ostrel.versioning.deprecation_listener', ApiDeprecationListener::class)
                ->args([$config['versioning']['deprecated']])
                ->tag('kernel.event_subscriber');
        }

        $services->set('ostrel.view.format_negotiator', FormatNegotiator::class)
            ->args([array_values(array_unique($config['view']['formats']))]);

        if ($config['view']['enabled']) {
            $services->set('ostrel.view.format_negotiation_listener', FormatNegotiationListener::class)
                ->args([service('ostrel.view.format_negotiator')])
                ->tag('kernel.event_subscriber');

            $services->set('ostrel.view.view_listener', ViewListener::class)
                ->args([service('serialize_controller_result_listener'), service('ostrel.pagination.collection_representation')])
                ->tag('kernel.event_subscriber');
        }

        $services->set('ostrel.pagination.settings', PaginationSettings::class)
            ->args([
                $config['pagination']['items_per_page'],
                $config['pagination']['max_items_per_page'],
                $config['pagination']['page_parameter'],
                $config['pagination']['items_per_page_parameter'],
                $config['pagination']['cursor_parameter'],
            ]);

        $services->set('ostrel.pagination.value_resolver', PaginationValueResolver::class)
            ->args([service('ostrel.pagination.settings')])
            ->tag('controller.argument_value_resolver', ['priority' => 150]);

        // The cursor parameter is only reserved on cursor routes
        $container->setParameter(ReservedParametersPass::PARAMETER, array_values(array_diff(self::reservedParameters($config), [$config['pagination']['cursor_parameter']])));
        $container->setParameter(ReservedParametersPass::CURSOR_PARAMETER, $config['pagination']['cursor_parameter']);

        $services->set('ostrel.sorting.value_resolver', SortValueResolver::class)
            ->args([$config['sorting']['parameter']])
            ->tag('controller.argument_value_resolver', ['priority' => 150]);

        $services->set('ostrel.sorting.unsortable_route_listener', UnsortableRouteListener::class)
            ->args([$config['sorting']['parameter']])
            ->tag('kernel.event_subscriber');

        $services->set('ostrel.pagination.collection_representation', CollectionRepresentation::class)
            ->args([service('ostrel.pagination.settings'), service('object_mapper')]);

        $services->set('ostrel.view.entity_detector', EntityDetector::class)
            ->args([service('doctrine')->nullOnInvalid()]);

        // Before the built-in normalizers
        $services->set('ostrel.view.entity_guard_normalizer', EntityGuardNormalizer::class)
            ->args([service('ostrel.view.entity_detector')])
            ->tag('serializer.normalizer', ['priority' => 1000]);

        if ($config['errors']['enabled']) {
            $this->loadErrors($config, $configurator);
        }

        // Removed by DataCollectorPass without the profiler; "framework.exceptions" is set by ExceptionMappingPass
        $services->set(DataCollectorPass::COLLECTOR_ID, OstrelDataCollector::class)
            ->args([
                service('ostrel.view.format_negotiator'),
                $config['view']['enabled'],
                service('ostrel.error.scope')->nullOnInvalid(),
                [],
                $config['versioning']['deprecated'],
            ])
            ->tag('data_collector', ['id' => 'ostrel'])
            ->tag('kernel.event_subscriber');

        if ($config['openapi']['enabled']) {
            $this->loadOpenApi($config, $configurator, $container);
        }

        // Optional integrations (ADR 0017, ADR 0019)
        $bundles = (array) $container->getParameter('kernel.bundles');
        if (\in_array(MakerBundle::class, $bundles, true)) {
            $this->loadMaker($configurator, self::reservedParameters($config));
        }
        if (\in_array(DoctrineBundle::class, $bundles, true)) {
            $this->loadDoctrine($configurator);
        }
    }

    /**
     * @param array{errors: array{paths: list<string>, instance: 'uuid'|'none'}} $config
     */
    private function loadErrors(array $config, ContainerConfigurator $configurator): void
    {
        $services = $configurator->services();

        $services->set('ostrel.error.scope', ProblemScope::class)
            ->args([$config['errors']['paths']]);

        $services->set('ostrel.error.instances', ProblemInstances::class)
            ->args(['uuid' === $config['errors']['instance']])
            ->tag('kernel.reset', ['method' => 'reset']);

        // "framework.exceptions" is set by ExceptionMappingPass
        $services->set(ExceptionMappingPass::LISTENER_ID, ProblemExceptionListener::class)
            ->args([service('ostrel.error.scope'), service('ostrel.error.instances'), []])
            ->tag('kernel.event_subscriber');

        $services->set('ostrel.error.renderer', ProblemErrorRenderer::class)
            ->decorate('error_renderer')
            ->args([
                service('.inner'),
                service('serializer'),
                service('request_stack'),
                service('ostrel.view.format_negotiator'),
                service('ostrel.error.scope'),
                service('ostrel.error.instances'),
                param('kernel.debug'),
            ]);

        // Before the Symfony ProblemNormalizer (-890), which it completes
        $services->set('ostrel.error.problem_normalizer', ProblemNormalizer::class)
            ->args([service('serializer.normalizer.problem'), service('ostrel.error.instances')])
            ->tag('serializer.normalizer', ['priority' => -880]);

        if (class_exists(LogRecord::class)) {
            $services->set('ostrel.error.monolog_processor', ProblemInstanceProcessor::class)
                ->args([service('ostrel.error.instances')])
                ->tag('monolog.processor');
        }
    }

    /**
     * @param array{
     *     view: array{enabled: bool, formats: non-empty-list<string>},
     *     pagination: array{items_per_page: int, max_items_per_page: int|false, page_parameter: string, items_per_page_parameter: string, cursor_parameter: string},
     *     sorting: array{parameter: string},
     *     versioning: array{prefix: string, deprecated: array<string, array{since: string, sunset: string|null, link: string|null}>},
     *     errors: array{enabled: bool},
     *     openapi: array{path: string|null, info: array{title: string, version: string, description: string|null}},
     * } $config
     */
    private function loadOpenApi(array $config, ContainerConfigurator $configurator, ContainerBuilder $container): void
    {
        $container->registerForAutoconfiguration(OpenApiProcessorInterface::class)->addTag(OpenApiProcessorInterface::TAG);

        $services = $configurator->services();
        $formats = array_values(array_unique($config['view']['formats']));

        // "framework.exceptions" is set by ExceptionMappingPass
        $services->set(ExceptionMappingPass::OPENAPI_FACTORY_ID, DocumentFactory::class)
            ->args([
                service('router'),
                service('validator')->nullOnInvalid(),
                service('ostrel.pagination.settings'),
                $config['sorting']['parameter'],
                $formats,
                $config['openapi']['info'],
                tagged_iterator(OpenApiProcessorInterface::TAG),
                [],
                $config['errors']['enabled'],
            ])
            ->arg('$entities', service('ostrel.view.entity_detector'))
            ->arg('$deprecatedVersions', array_map(strval(...), array_keys($config['versioning']['deprecated'])));

        $services->set('ostrel.openapi.document', OpenApiDocument::class)
            ->args([
                service(ExceptionMappingPass::OPENAPI_FACTORY_ID),
                service('config_cache_factory'),
                param('kernel.cache_dir'),
                // The file name changes with the configuration the document depends on
                hash('xxh128', serialize([$formats, $config['pagination'], $config['sorting'], $config['errors']['enabled'], $config['openapi']['info'], $config['versioning']])),
            ]);

        $services->set('ostrel.openapi.cache_warmer', OpenApiCacheWarmer::class)
            ->args([service('ostrel.openapi.document')])
            ->tag('kernel.cache_warmer');

        $services->set('ostrel.openapi.dump_command', DumpOpenApiCommand::class)
            ->args([service('ostrel.openapi.document')])
            ->tag('console.command');

        if (null !== $config['openapi']['path']) {
            // Served by a route of the "ostrel.dto_routes" resource
            $services->set(DtoRouteLoader::OPENAPI_CONTROLLER, OpenApiController::class)
                ->args([service('ostrel.openapi.document')])
                ->public()
                ->tag('controller.service_arguments');
        }
    }

    private function loadDoctrine(ContainerConfigurator $configurator): void
    {
        $services = $configurator->services();

        $services->set('ostrel.doctrine.query_paginator', QueryPaginator::class)
            ->args([service('object_mapper')])
            ->alias(QueryPaginator::class, 'ostrel.doctrine.query_paginator');

        $services->set('ostrel.doctrine.query_filter', QueryFilter::class)
            ->alias(QueryFilter::class, 'ostrel.doctrine.query_filter');

        // Ignored when the application only uses DBAL
        $services->set('ostrel.doctrine.entity_value_resolver', EntityValueResolver::class)
            ->decorate('doctrine.orm.entity_value_resolver', null, 0, ContainerInterface::IGNORE_ON_INVALID_REFERENCE)
            ->args([service('.inner'), service('doctrine')->nullOnInvalid()]);
    }

    /**
     * @param list<string> $reserved Query parameters reserved by pagination and sorting, cursor included
     */
    private function loadMaker(ContainerConfigurator $configurator, array $reserved): void
    {
        $services = $configurator->services();

        $services->set('ostrel.maker.class_fields', ClassFields::class);
        $services->set('ostrel.maker.dto_generator', DtoGenerator::class);
        $services->set('ostrel.maker.field_provider', FieldProvider::class)
            ->args([service('ostrel.maker.class_fields'), $reserved]);

        $services->set('ostrel.maker.controller', MakeController::class)
            ->tag('maker.command');
        $services->set('ostrel.maker.handler', MakeHandler::class)
            ->tag('maker.command');

        foreach (['dto' => MakeDto::class, 'filter' => MakeFilter::class] as $name => $class) {
            $services->set('ostrel.maker.'.$name, $class)
                ->args([service('ostrel.maker.field_provider'), service('ostrel.maker.dto_generator')])
                ->tag('maker.command');
        }

        $services->set('ostrel.maker.crud_generator', CrudGenerator::class);
        $services->set('ostrel.maker.crud', MakeCrud::class)
            ->args([
                service('ostrel.maker.field_provider'),
                service('ostrel.maker.dto_generator'),
                service('ostrel.maker.crud_generator'),
                service('doctrine')->nullOnInvalid(),
            ])
            ->tag('maker.command');
    }

    /**
     * Whether a feature is enabled in the configuration being validated.
     *
     * @param array<array-key, mixed> $config
     */
    private static function enabled(array $config, string $feature): bool
    {
        $node = $config[$feature] ?? null;

        return !\is_array($node) || false !== ($node['enabled'] ?? true);
    }

    /**
     * Whether a date of the "versioning.deprecated" configuration is valid, or absent.
     */
    private static function isDate(mixed $date): bool
    {
        if (null === $date) {
            return true;
        }
        if (!\is_string($date)) {
            return false;
        }

        try {
            ApiVersioning::date($date);
        } catch (\Exception) {
            return false;
        }

        return true;
    }

    /**
     * @param array<array-key, mixed> $config
     *
     * @return list<string>
     */
    private static function reservedParameters(array $config): array
    {
        $pagination = \is_array($config['pagination'] ?? null) ? $config['pagination'] : [];
        $sorting = \is_array($config['sorting'] ?? null) ? $config['sorting'] : [];

        return array_map(static fn (mixed $name): string => \is_scalar($name) ? (string) $name : '', [
            $pagination['page_parameter'] ?? 'page',
            $pagination['items_per_page_parameter'] ?? 'itemsPerPage',
            $pagination['cursor_parameter'] ?? 'cursor',
            $sorting['parameter'] ?? 'sort',
        ]);
    }
}
