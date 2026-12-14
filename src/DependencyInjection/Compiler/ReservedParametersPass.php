<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\DependencyInjection\Compiler;

use Ostrel\Attribute\GetList;
use Ostrel\DependencyInjection\HttpMethodRouteConfigurator;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\LogicException;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Serializer\Attribute\SerializedName;

/**
 * Checks that the filter DTOs of #[GetList] routes do not declare the query
 * parameters reserved by pagination and sorting (ADR 0013).
 *
 * Covers controllers registered as services and routes declared on DTOs.
 *
 * @internal
 */
final class ReservedParametersPass implements CompilerPassInterface
{
    /**
     * Container parameter holding the reserved query parameter names.
     */
    public const string PARAMETER = 'ostrel.reserved_query_parameters';

    /**
     * Container parameter holding the cursor parameter, only reserved on cursor routes (ADR 0022).
     */
    public const string CURSOR_PARAMETER = 'ostrel.reserved_cursor_parameter';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasParameter(self::PARAMETER)) {
            return;
        }

        /** @var list<string> $common */
        $common = $container->getParameter(self::PARAMETER);
        $cursor = $container->hasParameter(self::CURSOR_PARAMETER) ? $container->getParameter(self::CURSOR_PARAMETER) : null;
        $reserved = static fn (GetList $list): array => 'cursor' === $list->pagination && \is_string($cursor) ? [...$common, $cursor] : $common;

        foreach (array_keys($container->findTaggedServiceIds('controller.service_arguments')) as $id) {
            if (null === $class = self::class($container, $id)) {
                continue;
            }

            $classList = ($class->getAttributes(GetList::class)[0] ?? null)?->newInstance();
            foreach ($class->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
                foreach ($method->getAttributes(GetList::class) as $attribute) {
                    self::checkMethod($method, $reserved($attribute->newInstance()));
                }
                if (null !== $classList && '__invoke' === $method->name) {
                    self::checkMethod($method, $reserved($classList));
                }
            }
        }

        foreach (array_keys($container->findTaggedResourceIds(HttpMethodRouteConfigurator::DTO_ROUTE_TAG)) as $id) {
            if (null === $dto = self::class($container, $id)) {
                continue;
            }

            foreach ($dto->getAttributes(GetList::class) as $attribute) {
                $list = $attribute->newInstance();
                $handler = $list->handler;
                if (null === $handler) {
                    continue;
                }

                self::checkClass($dto, $reserved($list), \sprintf('declaring the #[GetList] route handled by "%s"', $handler));
                if (method_exists($handler, '__invoke')) {
                    self::checkMethod(new \ReflectionMethod($handler, '__invoke'), $reserved($list));
                }
            }
        }
    }

    /**
     * @return \ReflectionClass<object>|null
     */
    private static function class(ContainerBuilder $container, string $id): ?\ReflectionClass
    {
        $class = $container->getParameterBag()->resolveValue($container->getDefinition($id)->getClass());

        return \is_string($class) && class_exists($class) ? new \ReflectionClass($class) : null;
    }

    /**
     * @param list<string> $reserved
     */
    private static function checkMethod(\ReflectionMethod $method, array $reserved): void
    {
        foreach ($method->getParameters() as $parameter) {
            $mapping = $parameter->getAttributes(MapQueryString::class, \ReflectionAttribute::IS_INSTANCEOF)[0] ?? null;
            $type = $parameter->getType();

            // A filter mapped under a key (?filter[author]=) cannot conflict
            if (null === $mapping || null !== $mapping->newInstance()->key || !$type instanceof \ReflectionNamedType || !class_exists($type->getName())) {
                continue;
            }

            self::checkClass(new \ReflectionClass($type->getName()), $reserved, \sprintf('mapped by "%s::%s()"', $method->class, $method->name));
        }
    }

    /**
     * @param \ReflectionClass<object> $class
     * @param list<string>             $reserved
     */
    private static function checkClass(\ReflectionClass $class, array $reserved, string $usage): void
    {
        $names = [];
        foreach ($class->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
            // The query string is read by the serializer: #[SerializedName] gives the parameter name
            $serialized = array_map(static fn (\ReflectionAttribute $attribute): string => $attribute->newInstance()->serializedName, $property->getAttributes(SerializedName::class));
            $names = [...$names, ...([] !== $serialized ? $serialized : [$property->name])];
        }
        foreach ($class->getConstructor()?->getParameters() ?? [] as $parameter) {
            if (!$parameter->isPromoted()) {
                $names[] = $parameter->name;
            }
        }

        if ([] !== $conflicts = array_values(array_unique(array_intersect($names, $reserved)))) {
            throw new LogicException(\sprintf('The filter DTO "%s" %s declares "%s", reserved for pagination and sorting. Rename it, or the reserved query parameter in the "ostrel" configuration.', $class->name, $usage, implode('", "', $conflicts)));
        }
    }
}
