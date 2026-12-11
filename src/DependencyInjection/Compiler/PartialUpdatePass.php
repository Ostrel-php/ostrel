<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\DependencyInjection\Compiler;

use Ostrel\Attribute\Patch;
use Ostrel\DependencyInjection\HttpMethodRouteConfigurator;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\LogicException;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;

/**
 * Checks that the payload DTOs of #[Patch] routes accept absent fields, and
 * that the fields they receive are written (ADR 0018).
 *
 * Covers controllers registered as services and routes declared on DTOs.
 *
 * @internal
 */
final class PartialUpdatePass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        foreach (array_keys($container->findTaggedServiceIds('controller.service_arguments')) as $id) {
            $name = $container->getParameterBag()->resolveValue($container->getDefinition($id)->getClass());
            if (!\is_string($name) || !class_exists($name)) {
                continue;
            }

            $class = new \ReflectionClass($name);
            $classIsPatch = [] !== $class->getAttributes(Patch::class);
            foreach ($class->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
                if ([] !== $method->getAttributes(Patch::class) || ($classIsPatch && '__invoke' === $method->name)) {
                    self::checkMethod($container, $method);
                }
            }
        }

        foreach (array_keys($container->findTaggedResourceIds(HttpMethodRouteConfigurator::DTO_ROUTE_TAG)) as $id) {
            $name = $container->getParameterBag()->resolveValue($container->getDefinition($id)->getClass());
            if (!\is_string($name) || !class_exists($name)) {
                continue;
            }

            foreach ((new \ReflectionClass($name))->getAttributes(Patch::class) as $attribute) {
                $handler = $attribute->newInstance()->handler;
                if (null !== $handler && $container->has($handler)) {
                    $handler = $container->getParameterBag()->resolveValue($container->findDefinition($handler)->getClass() ?? $handler);
                }
                if (\is_string($handler) && method_exists($handler, '__invoke')) {
                    self::checkMethod($container, new \ReflectionMethod($handler, '__invoke'));
                }
            }
        }
    }

    private static function checkMethod(ContainerBuilder $container, \ReflectionMethod $method): void
    {
        foreach ($method->getParameters() as $parameter) {
            $mapping = $parameter->getAttributes(MapRequestPayload::class, \ReflectionAttribute::IS_INSTANCEOF)[0] ?? null;
            $type = $parameter->getType();
            if (null === $mapping || !$type instanceof \ReflectionNamedType || $type->isBuiltin()) {
                continue;
            }

            // Also rebuilds the container when the DTO changes
            $class = $container->getReflectionClass($type->getName(), false);
            if (null !== $class) {
                self::checkClass($class, self::groups($mapping->newInstance()->validationGroups), \sprintf('%s::%s()', $method->class, $method->name));
            }
        }
    }

    /**
     * @param \ReflectionClass<object> $class
     * @param list<string>             $groups Validation groups of the payload
     */
    private static function checkClass(\ReflectionClass $class, array $groups, string $usage): void
    {
        $parameters = array_map(static fn (\ReflectionParameter $parameter): string => $parameter->name, $class->getConstructor()?->getParameters() ?? []);

        foreach ($class->getProperties() as $property) {
            // Initialized without the payload, or by the constructor
            if ($property->isStatic() || $property->isVirtual() || $property->hasDefaultValue() || \in_array($property->name, $parameters, true)) {
                continue;
            }

            if ($property->isPublic() && $property->isReadOnly()) {
                throw new LogicException(\sprintf('The property "%s::$%s", mapped by the #[Patch] route of "%s", is readonly and is not a constructor parameter: the value sent by the client would be silently ignored. Remove "readonly".', $class->name, $property->name, $usage));
            }

            foreach ($property->getAttributes(Constraint::class, \ReflectionAttribute::IS_INSTANCEOF) as $attribute) {
                if (!is_a($attribute->getName(), NotBlank::class, true) && !is_a($attribute->getName(), NotNull::class, true)) {
                    continue;
                }

                $constraint = $attribute->newInstance();
                // Like the Validator, the short class name is an alias of the "Default" group
                $constraint->addImplicitGroupName($property->getDeclaringClass()->getShortName());
                if (($constraint instanceof NotBlank && $constraint->allowNull) || [] === array_intersect($constraint->groups ?? [], $groups)) {
                    continue;
                }

                $fix = $constraint instanceof NotBlank ? 'Use "NotBlank(allowNull: true)"' : 'Remove "NotNull"';

                throw new LogicException(\sprintf('The constraint "%s" of "%s::$%s", mapped by the #[Patch] route of "%s", rejects the requests that do not hold this field. %s: a type that is not nullable already rejects null.', $attribute->getName(), $class->name, $property->name, $usage, $fix));
            }
        }
    }

    /**
     * The static validation groups of the payload; none when they are only known at runtime.
     *
     * @return list<string>
     */
    private static function groups(mixed $groups): array
    {
        return match (true) {
            null === $groups, [] === $groups => [Constraint::DEFAULT_GROUP],
            \is_string($groups) => [$groups],
            \is_array($groups) => array_values(array_filter($groups, \is_string(...))),
            default => [],
        };
    }
}
