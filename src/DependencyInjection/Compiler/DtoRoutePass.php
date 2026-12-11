<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\DependencyInjection\Compiler;

use Ostrel\Attribute\HttpMethodRoute;
use Ostrel\DependencyInjection\HttpMethodRouteConfigurator;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\LogicException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Collects the input DTOs declaring routes, checks their handlers and
 * registers the handlers as controllers.
 *
 * Must run before RegisterControllerArgumentLocatorsPass.
 *
 * @internal
 */
final class DtoRoutePass implements CompilerPassInterface
{
    public const string LOADER_ID = 'ostrel.routing.dto_route_loader';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(self::LOADER_ID)) {
            return;
        }

        $classes = [];
        foreach (array_keys($container->findTaggedResourceIds(HttpMethodRouteConfigurator::DTO_ROUTE_TAG)) as $id) {
            $class = $container->getParameterBag()->resolveValue($container->getDefinition($id)->getClass());
            if (!\is_string($class) || !class_exists($class)) {
                throw new LogicException(\sprintf('The class of the service "%s" tagged "%s" cannot be found.', $id, HttpMethodRouteConfigurator::DTO_ROUTE_TAG));
            }

            foreach ((new \ReflectionClass($class))->getAttributes(HttpMethodRoute::class, \ReflectionAttribute::IS_INSTANCEOF) as $attribute) {
                $handler = $attribute->newInstance()->handler;
                if (null !== $handler) {
                    $this->registerHandler($container, $class, $handler);
                }
            }

            $classes[$class] = true;
        }

        $container->getDefinition(self::LOADER_ID)->replaceArgument(0, array_keys($classes));
    }

    /**
     * @param class-string $dto
     */
    private function registerHandler(ContainerBuilder $container, string $dto, string $handler): void
    {
        if (!$container->has($handler)) {
            throw new LogicException(\sprintf('The handler "%s" of the route declared on "%s" is not a service. Register it as a service, for instance by placing it under "src/".', $handler, $dto));
        }

        $definition = $container->findDefinition($handler);
        $class = $container->getParameterBag()->resolveValue($definition->getClass() ?? $handler);
        if (!\is_string($class) || !class_exists($class)) {
            throw new LogicException(\sprintf('The class of the handler "%s" of the route declared on "%s" cannot be found.', $handler, $dto));
        }

        $reflection = new \ReflectionClass($class);
        if (!$reflection->hasMethod('__invoke') || !$reflection->getMethod('__invoke')->isPublic()) {
            throw new LogicException(\sprintf('The handler "%s" of the route declared on "%s" must have a public "__invoke()" method.', $handler, $dto));
        }

        if (self::declaresRoutes($reflection)) {
            throw new LogicException(\sprintf('The handler "%s" of the route declared on "%s" must not declare routes itself.', $handler, $dto));
        }

        if (!self::acceptsDto($reflection->getMethod('__invoke'), $dto)) {
            throw new LogicException(\sprintf('The method "%s::__invoke()" must have a parameter typed "%s", the input DTO declaring its route.', $handler, $dto));
        }

        if (!$definition->hasTag('controller.service_arguments')) {
            $definition->addTag('controller.service_arguments');
        }
    }

    /**
     * @param \ReflectionClass<object> $class
     */
    private static function declaresRoutes(\ReflectionClass $class): bool
    {
        if ([] !== $class->getAttributes(Route::class, \ReflectionAttribute::IS_INSTANCEOF)) {
            return true;
        }

        foreach ($class->getMethods() as $method) {
            if ([] !== $method->getAttributes(Route::class, \ReflectionAttribute::IS_INSTANCEOF)) {
                return true;
            }
        }

        return false;
    }

    private static function acceptsDto(\ReflectionMethod $method, string $dto): bool
    {
        foreach ($method->getParameters() as $parameter) {
            $type = $parameter->getType();
            $types = $type instanceof \ReflectionUnionType ? $type->getTypes() : [$type];
            foreach ($types as $named) {
                if ($named instanceof \ReflectionNamedType && $dto === $named->getName()) {
                    return true;
                }
            }
        }

        return false;
    }
}
