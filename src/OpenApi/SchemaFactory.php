<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\OpenApi;

use Symfony\Component\TypeInfo\Type;
use Symfony\Component\TypeInfo\Type\ArrayShapeType;
use Symfony\Component\TypeInfo\Type\BackedEnumType;
use Symfony\Component\TypeInfo\Type\BuiltinType;
use Symfony\Component\TypeInfo\Type\CollectionType;
use Symfony\Component\TypeInfo\Type\EnumType;
use Symfony\Component\TypeInfo\Type\GenericType;
use Symfony\Component\TypeInfo\Type\NullableType;
use Symfony\Component\TypeInfo\Type\ObjectType;
use Symfony\Component\TypeInfo\Type\UnionType;
use Symfony\Component\TypeInfo\TypeIdentifier;
use Symfony\Component\TypeInfo\TypeResolver\TypeResolverInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Mapping\PropertyMetadataInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Builds the JSON Schemas of PHP types, and the components of the classes
 * they use (ADR 0014).
 *
 * One instance per document: it accumulates components and the classes read.
 *
 * @internal
 */
final class SchemaFactory
{
    public const string REF_PREFIX = '#/components/schemas/';

    /**
     * @var array<string, array<string, mixed>|\stdClass>
     */
    private array $components = [];

    /**
     * Component names, by class and validation groups.
     *
     * @var array<string, string>
     */
    private array $names = [];

    /**
     * @var array<class-string, true>
     */
    private array $classes = [];

    public function __construct(
        private readonly TypeResolverInterface $typeResolver,
        private readonly ?ValidatorInterface $validator,
        private readonly DocBlock $docBlock,
        private readonly ConstraintTranslator $constraints,
    ) {
    }

    /**
     * Adds a component not built from a class.
     *
     * @param array<string, mixed> $schema
     *
     * @return array{'$ref': string}
     */
    public function define(string $name, array $schema): array
    {
        $this->components[$name] = $schema;
        $this->names['#'.$name] = $name;

        return ['$ref' => self::REF_PREFIX.$name];
    }

    /**
     * Adds the component of a class not described by its properties, such as an exception.
     *
     * @param class-string         $class
     * @param array<string, mixed> $schema
     *
     * @return array{'$ref': string}
     */
    public function defineFor(string $class, array $schema): array
    {
        $key = $class.'#';
        $this->names[$key] ??= $this->name($class, ['Default']);
        $this->components[$this->names[$key]] = $schema;

        return ['$ref' => self::REF_PREFIX.$this->names[$key]];
    }

    /**
     * Whether a class is described by its own component.
     */
    public static function isDto(string $class): bool
    {
        foreach ([\DateTimeInterface::class, \DateTimeZone::class, \DateInterval::class, \UnitEnum::class, \ArrayObject::class, 'Symfony\Component\Uid\AbstractUid'] as $scalar) {
            if (is_a($class, $scalar, true)) {
                return false;
            }
        }

        return class_exists($class) && \stdClass::class !== $class && !(new \ReflectionClass($class))->isInternal();
    }

    /**
     * @return array<string, array<string, mixed>|\stdClass>
     */
    public function components(): array
    {
        ksort($this->components);

        return $this->components;
    }

    /**
     * The classes read to build the schemas.
     *
     * @return list<class-string>
     */
    public function classes(): array
    {
        return array_keys($this->classes);
    }

    /**
     * @param class-string $class
     */
    public function read(string $class): void
    {
        $this->classes[$class] = true;
    }

    /**
     * @return Type<mixed>
     */
    public function resolve(\ReflectionProperty|\ReflectionParameter|\ReflectionFunctionAbstract $subject): Type
    {
        return $this->typeResolver->resolve($subject);
    }

    /**
     * @param Type<mixed>  $type
     * @param list<string> $groups Validation groups of the classes used
     *
     * @return array<string, mixed>|\stdClass
     */
    public function forType(Type $type, array $groups = ['Default']): array|\stdClass
    {
        if ($type instanceof NullableType) {
            $schema = $this->forType($type->getWrappedType(), $groups);

            return $schema instanceof \stdClass ? $schema : self::nullable($schema);
        }

        return match (true) {
            $type instanceof BackedEnumType => self::enum($type->getClassName()),
            $type instanceof EnumType => new \stdClass(),
            $type instanceof ObjectType => $this->forClass($type->getClassName(), $groups),
            $type instanceof ArrayShapeType => $this->forShape($type, $groups),
            $type instanceof CollectionType => $this->forCollection($type, $groups),
            $type instanceof GenericType => $this->forType($type->getWrappedType(), $groups),
            $type instanceof UnionType => $this->forUnion($type, $groups),
            $type instanceof BuiltinType => self::builtin($type->getTypeIdentifier()),
            default => new \stdClass(),
        };
    }

    /**
     * The schema of a class: a reference to its component, or an inline
     * schema for the classes serialized as scalars.
     *
     * @param class-string $class
     * @param list<string> $groups
     *
     * @return array<string, mixed>|\stdClass
     */
    public function forClass(string $class, array $groups = ['Default']): array|\stdClass
    {
        if (is_a($class, \DateTimeInterface::class, true)) {
            return ['type' => 'string', 'format' => 'date-time'];
        }
        if (is_a($class, \DateTimeZone::class, true) || is_a($class, \DateInterval::class, true)) {
            return ['type' => 'string'];
        }
        // Symfony UIDs, without depending on the component
        if (is_a($class, 'Symfony\Component\Uid\Uuid', true)) {
            return ['type' => 'string', 'format' => 'uuid'];
        }
        if (is_a($class, 'Symfony\Component\Uid\AbstractUid', true)) {
            return ['type' => 'string'];
        }
        if (\stdClass::class === $class || is_a($class, \ArrayObject::class, true)) {
            return ['type' => 'object'];
        }
        if (is_a($class, \UnitEnum::class, true)) {
            return self::enum($class);
        }
        if (!self::isDto($class)) {
            return new \stdClass();
        }

        $key = $class.'#'.implode(',', $groups);
        if (!isset($this->names[$key])) {
            $this->names[$key] = $name = $this->name($class, $groups);
            // Placeholder for recursive classes
            $this->components[$name] = [];
            $this->components[$name] = $this->buildClass($class, $groups);
        }

        return ['$ref' => self::REF_PREFIX.$this->names[$key]];
    }

    /**
     * The schema of a class used as a partial payload: only the constructor
     * parameters without a default value are required (ADR 0018).
     *
     * Has its own component when the class is also used as a whole, so it must
     * be called after the other schemas are built.
     *
     * @param class-string $class
     * @param list<string> $groups
     *
     * @return array<string, mixed>|\stdClass
     */
    public function forPartialClass(string $class, array $groups = ['Default']): array|\stdClass
    {
        if (!self::isDto($class)) {
            return $this->forClass($class, $groups);
        }

        $key = $class.'#'.implode(',', $groups).'#partial';
        if (!isset($this->names[$key])) {
            // Nested classes are not partial: built first, they may use the same class as a whole
            $schema = $this->buildClass($class, $groups, true);
            $whole = $this->names[$class.'#'.implode(',', $groups)] ?? null;

            if (null !== $whole && $this->components[$whole] == $schema) {
                $this->names[$key] = $whole;
            } else {
                $this->names[$key] = $name = $this->name($class, $groups, null !== $whole);
                $this->components[$name] = $schema;
            }
        }

        return ['$ref' => self::REF_PREFIX.$this->names[$key]];
    }

    /**
     * The schema of a property, its constraints applied.
     *
     * @param list<string> $groups
     *
     * @return array{array<string, mixed>|\stdClass, bool} The schema and whether the property is required
     */
    public function forProperty(\ReflectionProperty $property, array $groups = ['Default']): array
    {
        $type = $this->resolve($property);
        $nullable = $type->isNullable();
        $baseType = $type instanceof NullableType ? $type->getWrappedType() : $type;

        $schema = $this->forType($baseType, $groups);
        [$schema, $constrained, $notNull] = $schema instanceof \stdClass
            ? [$schema, false, false]
            : $this->constraints->apply($schema, $this->propertyConstraints($property, $groups));

        if (!$schema instanceof \stdClass) {
            if ($nullable && !$notNull) {
                $schema = self::nullable($schema);
            }

            if (null !== $description = $this->propertyDescription($property)) {
                $schema = isset($schema['$ref']) ? ['allOf' => [$schema], 'description' => $description] : ['description' => $description] + $schema;
            }
        }

        $required = $constrained || (!$nullable && !self::hasDefault($property));

        return [$schema, $required];
    }

    /**
     * The public properties of a class.
     *
     * @param class-string $class
     *
     * @return list<\ReflectionProperty>
     */
    public static function properties(string $class): array
    {
        return array_values(array_filter(
            (new \ReflectionClass($class))->getProperties(\ReflectionProperty::IS_PUBLIC),
            static fn (\ReflectionProperty $property): bool => !$property->isStatic(),
        ));
    }

    /**
     * @param array<string, mixed> $schema
     *
     * @return array<string, mixed>
     */
    public static function nullable(array $schema): array
    {
        $type = $schema['type'] ?? null;
        if (\is_string($type) && !isset($schema['anyOf'])) {
            $schema['type'] = [$type, 'null'];
            if (isset($schema['enum']) && \is_array($schema['enum'])) {
                $schema['enum'][] = null;
            }

            return $schema;
        }

        return ['anyOf' => [$schema, ['type' => 'null']]];
    }

    /**
     * @param class-string $class
     * @param list<string> $groups
     *
     * @return array<string, mixed>
     */
    private function buildClass(string $class, array $groups, bool $partial = false): array
    {
        $this->read($class);
        $schema = ['type' => 'object'];

        [$summary, $description] = $this->docBlock->text((new \ReflectionClass($class))->getDocComment());
        if (null !== $summary) {
            $schema['description'] = null !== $description ? $summary."\n\n".$description : $summary;
        }

        $properties = [];
        $required = [];
        foreach (self::properties($class) as $property) {
            [$properties[$property->name], $isRequired] = $this->forProperty($property, $groups);
            if ($isRequired && (!$partial || self::isRequiredByConstructor($property))) {
                $required[] = $property->name;
            }
        }

        $schema['properties'] = [] !== $properties ? $properties : new \stdClass();
        if ([] !== $required) {
            $schema['required'] = $required;
        }

        return $schema;
    }

    /**
     * @param list<string> $groups
     *
     * @return list<Constraint>
     */
    private function propertyConstraints(\ReflectionProperty $property, array $groups): array
    {
        if (null === $this->validator) {
            return [];
        }

        $metadata = $this->validator->getMetadataFor($property->class);
        if (!method_exists($metadata, 'getPropertyMetadata')) {
            return [];
        }

        $constraints = [];
        /** @var list<PropertyMetadataInterface> $members */
        $members = $metadata->getPropertyMetadata($property->name);
        foreach ($members as $member) {
            foreach ($groups as $group) {
                foreach ($member->findConstraints($group) as $constraint) {
                    $constraints[spl_object_id($constraint)] = $constraint;
                }
            }
        }

        return array_values($constraints);
    }

    private function propertyDescription(\ReflectionProperty $property): ?string
    {
        $summary = $this->docBlock->text($property->getDocComment())[0];
        if (null === $summary && $property->isPromoted()) {
            $summary = $this->docBlock->parameter($property->getDeclaringClass()->getConstructor()?->getDocComment() ?? false, $property->name);
        }

        return $summary;
    }

    /**
     * @param list<string> $groups
     *
     * @return array<string, mixed>
     */
    private function forShape(ArrayShapeType $type, array $groups): array
    {
        $properties = [];
        $required = [];
        foreach ($type->getShape() as $key => ['type' => $valueType, 'optional' => $optional]) {
            $properties[(string) $key] = $this->forType($valueType, $groups);
            if (!$optional) {
                $required[] = (string) $key;
            }
        }

        $schema = ['type' => 'object', 'properties' => [] !== $properties ? $properties : new \stdClass()];
        if ([] !== $required) {
            $schema['required'] = $required;
        }

        return $schema;
    }

    /**
     * @param CollectionType<BuiltinType<TypeIdentifier::ARRAY>|BuiltinType<TypeIdentifier::ITERABLE>|ObjectType<object>|GenericType<BuiltinType<TypeIdentifier::ARRAY>|BuiltinType<TypeIdentifier::ITERABLE>|ObjectType<object>>> $type
     * @param list<string>                                                                                                                                                                                                         $groups
     *
     * @return array<string, mixed>
     */
    private function forCollection(CollectionType $type, array $groups): array
    {
        $values = $this->forType($type->getCollectionValueType(), $groups);
        $key = $type->getCollectionKeyType();

        if (!$type->isList() && $key instanceof BuiltinType && TypeIdentifier::STRING === $key->getTypeIdentifier()) {
            return ['type' => 'object', 'additionalProperties' => $values];
        }

        return ['type' => 'array', 'items' => $values];
    }

    /**
     * @param UnionType<Type<mixed>> $type
     * @param list<string>           $groups
     *
     * @return array<string, mixed>|\stdClass
     */
    private function forUnion(UnionType $type, array $groups): array|\stdClass
    {
        $schemas = [];
        foreach ($type->getTypes() as $member) {
            $schema = $this->forType($member, $groups);
            if ($schema instanceof \stdClass) {
                return $schema;
            }
            $schemas[json_encode($schema, \JSON_THROW_ON_ERROR)] = $schema;
        }

        return 1 === \count($schemas) ? array_values($schemas)[0] : ['anyOf' => array_values($schemas)];
    }

    /**
     * @return array<string, mixed>|\stdClass
     */
    private static function builtin(TypeIdentifier $identifier): array|\stdClass
    {
        return match ($identifier) {
            TypeIdentifier::INT => ['type' => 'integer'],
            TypeIdentifier::FLOAT => ['type' => 'number'],
            TypeIdentifier::STRING => ['type' => 'string'],
            TypeIdentifier::BOOL => ['type' => 'boolean'],
            TypeIdentifier::TRUE => ['type' => 'boolean', 'const' => true],
            TypeIdentifier::FALSE => ['type' => 'boolean', 'const' => false],
            TypeIdentifier::NULL => ['type' => 'null'],
            TypeIdentifier::OBJECT => ['type' => 'object'],
            TypeIdentifier::ARRAY, TypeIdentifier::ITERABLE => ['type' => ['array', 'object']],
            default => new \stdClass(),
        };
    }

    /**
     * @param class-string $class
     *
     * @return array<string, mixed>
     */
    private static function enum(string $class): array
    {
        if (!is_a($class, \BackedEnum::class, true)) {
            return ['type' => 'string'];
        }

        $values = array_map(static fn (\BackedEnum $case): int|string => $case->value, $class::cases());

        return ['type' => \is_int($values[0] ?? '') ? 'integer' : 'string', 'enum' => $values];
    }

    private static function hasDefault(\ReflectionProperty $property): bool
    {
        if ($property->hasDefaultValue()) {
            return true;
        }

        if (!$property->isPromoted()) {
            return false;
        }

        foreach ($property->getDeclaringClass()->getConstructor()?->getParameters() ?? [] as $parameter) {
            if ($parameter->name === $property->name) {
                return $parameter->isDefaultValueAvailable();
            }
        }

        return false;
    }

    private static function isRequiredByConstructor(\ReflectionProperty $property): bool
    {
        return array_any(
            $property->getDeclaringClass()->getConstructor()?->getParameters() ?? [],
            static fn (\ReflectionParameter $parameter): bool => $parameter->name === $property->name && !$parameter->isOptional(),
        );
    }

    /**
     * The short name of the class, made unique with its namespace when needed.
     *
     * @param class-string $class
     * @param list<string> $groups
     */
    private function name(string $class, array $groups, bool $partial = false): string
    {
        $suffix = ['Default'] === $groups ? '' : '-'.implode('-', $groups);
        $suffix .= $partial ? '-Partial' : '';
        $name = (new \ReflectionClass($class))->getShortName().$suffix;

        if (\in_array($name, $this->names, true)) {
            $name = str_replace('\\', '.', $class).$suffix;
        }

        return $name;
    }
}
