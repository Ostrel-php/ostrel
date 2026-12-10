<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Maker;

use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Id;
use Symfony\Component\PropertyInfo\Extractor\ReflectionExtractor;
use Symfony\Component\TypeInfo\Type\BuiltinType;
use Symfony\Component\TypeInfo\Type\CollectionType;
use Symfony\Component\TypeInfo\Type\NullableType;
use Symfony\Component\TypeInfo\TypeIdentifier;
use Symfony\Component\TypeInfo\TypeResolver\TypeResolver;

/**
 * Reads the fields of a DTO from the properties of an existing class, such as an entity.
 *
 * @internal
 */
final readonly class ClassFields
{
    /**
     * @param class-string $class
     *
     * @return array{list<Field>, array<string, string>} The fields, and the reasons why other properties are skipped
     */
    public function read(string $class, DtoType $type): array
    {
        $access = new ReflectionExtractor();
        $fields = [];
        $skipped = [];

        foreach (self::properties($class) as $property) {
            $name = $property->name;
            $phpType = $property->getType();

            $reason = match (true) {
                DtoType::Output !== $type && [] !== $property->getAttributes(Id::class) => 'identifier',
                !$phpType instanceof \ReflectionNamedType => 'no type, or several',
                !Field::supports($phpType->getName()) => \sprintf('type "%s" not supported', $phpType->getName()),
                DtoType::Output === $type && true !== $access->isReadable($class, $name) => 'not readable',
                DtoType::Partial === $type && true !== $access->isWritable($class, $name) => 'not writable',
                DtoType::Input === $type && true !== $access->isWritable($class, $name) && true !== $access->isInitializable($class, $name) => 'not writable',
                default => null,
            };

            if (null !== $reason) {
                $skipped[$name] = $reason;
            } elseif ($phpType instanceof \ReflectionNamedType) {
                $fields[] = self::field($property, $phpType);
            }
        }

        return [$fields, $skipped];
    }

    private static function field(\ReflectionProperty $property, \ReflectionNamedType $type): Field
    {
        // Entities often declare "?string $title = null" for a required column: the column decides
        $column = ($property->getAttributes(Column::class)[0] ?? null)?->newInstance();
        $identifier = [] !== $property->getAttributes(Id::class);

        return new Field(
            $property->name,
            $type->getName(),
            !$identifier && (null !== $column ? $column->nullable : $type->allowsNull()),
            'string' === $type->getName() ? $column?->length : null,
            'array' === $type->getName() ? self::itemType($property) : null,
        );
    }

    /**
     * The PHPDoc type of an array of scalars, "array<mixed>" otherwise.
     */
    private static function itemType(\ReflectionProperty $property): string
    {
        $type = TypeResolver::create()->resolve($property);
        $type = $type instanceof NullableType ? $type->getWrappedType() : $type;
        $item = $type instanceof CollectionType ? $type->getCollectionValueType() : null;
        if (!$type instanceof CollectionType || !$item instanceof BuiltinType || !$item->getTypeIdentifier()->isScalar()) {
            return 'array<mixed>';
        }

        $key = $type->getCollectionKeyType();
        $name = $item->getTypeIdentifier()->value;

        return match (true) {
            $type->isList() => \sprintf('list<%s>', $name),
            $key instanceof BuiltinType && \in_array($key->getTypeIdentifier(), [TypeIdentifier::INT, TypeIdentifier::STRING], true) => \sprintf('array<%s, %s>', $key->getTypeIdentifier()->value, $name),
            default => \sprintf('array<%s>', $name),
        };
    }

    /**
     * The properties of a class, then the private ones of its parents.
     *
     * @param class-string $class
     *
     * @return array<string, \ReflectionProperty>
     */
    private static function properties(string $class): array
    {
        $properties = [];
        for ($reflection = new \ReflectionClass($class); false !== $reflection; $reflection = $reflection->getParentClass()) {
            foreach ($reflection->getProperties() as $property) {
                if (!$property->isStatic()) {
                    $properties[$property->name] ??= $property;
                }
            }
        }

        return $properties;
    }
}
