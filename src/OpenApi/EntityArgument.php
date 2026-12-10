<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\OpenApi;

use Ostrel\View\EntityDetector;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpKernel\Attribute\ValueResolver;
use Symfony\Component\Routing\Route;

/**
 * A controller argument that Symfony loads from the path: "Book $book" with "/books/{id:book}".
 *
 * @internal
 */
final readonly class EntityArgument
{
    /**
     * @param class-string          $class
     * @param array<string, string> $fields Fields of the entity, by path variable
     */
    private function __construct(
        public string $class,
        public bool $nullable,
        private array $fields,
    ) {
    }

    /**
     * @return list<self>
     */
    public static function all(Route $route, \ReflectionMethod $method, EntityDetector $entities): array
    {
        $arguments = [];
        foreach ($method->getParameters() as $parameter) {
            $type = $parameter->getType();
            if (!$type instanceof \ReflectionNamedType || !class_exists($type->getName()) || !$entities->isEntity($type->getName())) {
                continue;
            }

            $fields = self::fields($route, $parameter, $entities->identifier($type->getName()));
            if (null !== $fields) {
                $arguments[] = new self($type->getName(), $parameter->allowsNull(), $fields);
            }
        }

        return $arguments;
    }

    /**
     * The property compared with a path variable.
     */
    public function property(string $variable): ?\ReflectionProperty
    {
        $field = $this->fields[$variable] ?? null;
        for ($class = new \ReflectionClass($this->class); null !== $field && false !== $class; $class = $class->getParentClass()) {
            if ($class->hasProperty($field)) {
                return $class->getProperty($field);
            }
        }

        return null;
    }

    /**
     * Same rules as the Symfony resolver.
     *
     * @return array<string, string>|null Null when the argument is not loaded from the path
     */
    private static function fields(Route $route, \ReflectionParameter $parameter, ?string $identifier): ?array
    {
        $variables = array_filter($route->compile()->getPathVariables(), \is_string(...));

        $attribute = ($parameter->getAttributes(MapEntity::class, \ReflectionAttribute::IS_INSTANCEOF)[0] ?? null)?->newInstance();
        if (null !== $attribute) {
            return match (true) {
                $attribute->disabled => null,
                null !== $attribute->expr => [],
                \is_array($attribute->id) => array_combine($attribute->id, $attribute->id),
                null !== $attribute->id => null !== $identifier ? [$attribute->id => $identifier] : [],
                [] !== ($attribute->mapping ?? []) => $attribute->mapping,
                default => self::fromPath($route, $parameter->name, $variables, $identifier),
            };
        }

        // Such as #[CurrentUser]
        if ([] !== $parameter->getAttributes(ValueResolver::class, \ReflectionAttribute::IS_INSTANCEOF)) {
            return null;
        }

        return self::fromPath($route, $parameter->name, $variables, $identifier);
    }

    /**
     * @param array<string> $variables
     *
     * @return array<string, string>|null
     */
    private static function fromPath(Route $route, string $name, array $variables, ?string $identifier): ?array
    {
        $fields = [];
        $mapping = $route->getDefault('_route_mapping');
        foreach (\is_array($mapping) ? $mapping : [] as $variable => $target) {
            // "{id:book}", or "{bookId:book.id}"
            [$argument, $field] = \is_array($target) ? [$target[0] ?? null, $target[1] ?? null] : [$target, $variable];
            if ($argument === $name && \is_string($variable) && \is_string($field)) {
                $fields[$variable] = $field;
            }
        }
        if ([] !== $fields) {
            return $fields;
        }

        foreach ([$name, 'id'] as $variable) {
            if (\in_array($variable, $variables, true)) {
                return null !== $identifier ? [$variable => $identifier] : [];
            }
        }

        return null;
    }
}
