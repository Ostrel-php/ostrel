<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Bridge\Doctrine;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;
use Ostrel\OpenApi\SchemaFactory;

/**
 * Adds the conditions described by a filter DTO to a query (ADR 0019).
 */
final readonly class QueryFilter
{
    private const string NEVER = '1 = 0';

    /**
     * Adds a condition for each property that has a value, changed with #[FilterBy].
     *
     * @param object $filter A filter DTO, see #[MapFilter]
     */
    public function apply(QueryBuilder $query, object $filter): void
    {
        $this->applyClass($query, new \ReflectionClass($filter), $filter, null, []);
    }

    /**
     * Checks every property, even without a value: a mistake shows at the first request.
     *
     * @param \ReflectionClass<object> $class
     * @param string|null              $parentField Field of the property holding a nested object
     * @param list<string>             $parents     Classes being applied, for those that hold themselves
     */
    private function applyClass(QueryBuilder $query, \ReflectionClass $class, ?object $filter, ?string $parentField, array $parents): void
    {
        foreach ($class->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
            $filterBy = ($property->getAttributes(FilterBy::class)[0] ?? null)?->newInstance() ?? new FilterBy();
            if ($property->isStatic() || !$filterBy->apply) {
                continue;
            }

            $value = null !== $filter && ($property->isVirtual() || $property->isInitialized($filter)) ? $property->getValue($filter) : null;
            $name = $filterBy->field ?? $parentField ?? $property->name;

            $type = $property->getType();
            $nested = $type instanceof \ReflectionNamedType && SchemaFactory::isDto($type->getName()) ? $type->getName() : null;
            if (null !== $nested && class_exists($nested)) {
                if (\is_object($value) || !\in_array($nested, [...$parents, $class->name], true)) {
                    $this->applyClass($query, new \ReflectionClass($nested), \is_object($value) ? $value : null, $name, [...$parents, $class->name]);
                }

                continue;
            }

            $usage = \sprintf('%s::$%s', $class->name, $property->name);
            $field = QueryField::find($query, $name) ?? throw new \LogicException(\sprintf('The filter property "%s" applies to "%s", which is not a field of the query. Set the field with #[FilterBy(field: ...)], or use #[FilterBy(apply: false)].', $usage, $name));
            if (\in_array($field->type, [Types::JSON, Types::SIMPLE_ARRAY], true)) {
                throw new \LogicException(\sprintf('The filter property "%s" applies to "%s", whose type "%s" cannot be compared. Use #[FilterBy(apply: false)], and write the condition.', $usage, $name, $field->type));
            }

            self::addCondition($query, $field, $filterBy->operator, $value, $usage);
        }
    }

    private static function addCondition(QueryBuilder $query, QueryField $field, FilterOperator $operator, mixed $value, string $usage): void
    {
        if (null === $value || [] === $value || ('' === $value && $operator->isText())) {
            return;
        }

        if ($operator->isText()) {
            if (!\is_string($value)) {
                throw new \LogicException(\sprintf('The filter property "%s" must be a string to use the operator "%s", %s given.', $usage, $operator->name, get_debug_type($value)));
            }

            self::addText($query, $field, $operator, $value);

            return;
        }

        if (\is_array($value)) {
            if (FilterOperator::Equal !== $operator) {
                throw new \LogicException(\sprintf('The filter property "%s" is a list, which the operator "%s" does not support.', $usage, $operator->name));
            }

            self::addList($query, $field, $value);

            return;
        }

        $value = self::normalize($field, $value);
        $platform = $query->getEntityManager()->getConnection()->getDatabasePlatform();
        if (0 !== $position = ColumnLimits::compare($platform, $field->type, $value)) {
            // Over the range, every value is lower; under it, every value is greater
            $always = 1 === $position
                ? \in_array($operator, [FilterOperator::LessThan, FilterOperator::LessThanOrEqual], true)
                : \in_array($operator, [FilterOperator::GreaterThan, FilterOperator::GreaterThanOrEqual], true);
            $query->andWhere($always ? $field->path.' IS NOT NULL' : self::NEVER);

            return;
        }
        if (\is_string($value) && !ColumnLimits::acceptsText($platform, $value)) {
            $query->andWhere(self::NEVER);

            return;
        }

        $parameter = self::parameter($query);
        $query->andWhere(\sprintf('%s %s :%s', $field->path, $operator->symbol(), $parameter))->setParameter($parameter, $value, $field->type);
    }

    /**
     * Compares in lower case: the case sensitivity of LIKE depends on the database.
     */
    private static function addText(QueryBuilder $query, QueryField $field, FilterOperator $operator, string $value): void
    {
        if (!ColumnLimits::acceptsText($query->getEntityManager()->getConnection()->getDatabasePlatform(), $value)) {
            $query->andWhere(self::NEVER);

            return;
        }

        // The wildcards sent by the client are ordinary characters
        $pattern = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value).'%';
        $parameter = self::parameter($query);
        $query->andWhere(\sprintf("LOWER(%s) LIKE LOWER(:%s) ESCAPE '!'", $field->path, $parameter))
            ->setParameter($parameter, FilterOperator::Contains === $operator ? '%'.$pattern : $pattern);
    }

    /**
     * @param array<mixed> $values
     */
    private static function addList(QueryBuilder $query, QueryField $field, array $values): void
    {
        $connection = $query->getEntityManager()->getConnection();
        $platform = $connection->getDatabasePlatform();

        $accepted = [];
        foreach ($values as $value) {
            $value = self::normalize($field, $value);
            if (0 === ColumnLimits::compare($platform, $field->type, $value) && (!\is_string($value) || ColumnLimits::acceptsText($platform, $value))) {
                $accepted[] = null !== $field->type ? $connection->convertToDatabaseValue($value, $field->type) : $value;
            }
        }

        if ([] === $accepted) {
            $query->andWhere(self::NEVER);

            return;
        }

        $parameter = self::parameter($query);
        $query->andWhere(\sprintf('%s IN (:%s)', $field->path, $parameter))->setParameter($parameter, $accepted);
    }

    /**
     * The value as expected by the Doctrine type of the field.
     */
    private static function normalize(QueryField $field, mixed $value): mixed
    {
        return match (true) {
            $value instanceof \BackedEnum => $value->value,
            // Each date type only accepts one of the two classes
            $value instanceof \DateTimeInterface && \in_array($field->type, [Types::DATE_MUTABLE, Types::DATETIME_MUTABLE, Types::DATETIMETZ_MUTABLE, Types::TIME_MUTABLE], true) => \DateTime::createFromInterface($value),
            $value instanceof \DateTimeInterface => \DateTimeImmutable::createFromInterface($value),
            default => $value,
        };
    }

    /**
     * A parameter name that the query does not use.
     */
    private static function parameter(QueryBuilder $query): string
    {
        $index = $query->getParameters()->count();
        while (null !== $query->getParameter('filter_'.$index)) {
            ++$index;
        }

        return 'filter_'.$index;
    }
}
