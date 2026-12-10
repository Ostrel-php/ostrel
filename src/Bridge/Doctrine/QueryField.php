<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Bridge\Doctrine;

use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query\Expr\Join;
use Doctrine\ORM\QueryBuilder;

/**
 * A field of an entity selected or joined by a query.
 *
 * @internal
 */
final readonly class QueryField
{
    /**
     * @param string      $path DQL path
     * @param string|null $type Doctrine type, null when unknown
     */
    private function __construct(
        public string $path,
        public ?string $type,
    ) {
    }

    /**
     * @param string $name Field of the root entity, or DQL path using the alias of a join
     *
     * @return self|null Null when the field does not exist
     */
    public static function find(QueryBuilder $query, string $name): ?self
    {
        $root = RootEntity::of($query);
        // Also the fields of embeddables, such as "price.amount"
        if (null !== $field = self::of($query, $root->metadata, $root->alias, $name)) {
            return $field;
        }

        if (!str_contains($name, '.')) {
            return null;
        }

        [$alias, $name] = explode('.', $name, 2);
        $metadata = self::aliases($query, $root)[$alias] ?? null;

        return null !== $metadata ? self::of($query, $metadata, $alias, $name) : null;
    }

    /**
     * @param ClassMetadata<object> $metadata
     */
    private static function of(QueryBuilder $query, ClassMetadata $metadata, string $alias, string $name): ?self
    {
        if ($metadata->hasField($name)) {
            return new self($alias.'.'.$name, $metadata->getTypeOfField($name));
        }

        // Compared with the identifier of the associated entity
        if ($metadata->isSingleValuedAssociation($name)) {
            $target = $query->getEntityManager()->getClassMetadata($metadata->getAssociationTargetClass($name));
            $identifiers = $target->getIdentifierFieldNames();

            return new self($alias.'.'.$name, 1 === \count($identifiers) && $target->hasField($identifiers[0]) ? $target->getTypeOfField($identifiers[0]) : null);
        }

        return null;
    }

    /**
     * The entities of the query, by alias.
     *
     * @return array<string, ClassMetadata<object>>
     */
    private static function aliases(QueryBuilder $query, RootEntity $root): array
    {
        $aliases = [$root->alias => $root->metadata];
        $joins = $query->getDQLPart('join');

        foreach (\is_array($joins) ? $joins : [] as $rootJoins) {
            foreach (\is_array($rootJoins) ? $rootJoins : [] as $join) {
                if (!$join instanceof Join || null === $join->getAlias()) {
                    continue;
                }

                // "b.author", or the name of a class
                $parts = explode('.', $join->getJoin(), 2);
                $class = match (true) {
                    1 === \count($parts) => $parts[0],
                    isset($aliases[$parts[0]]) && $aliases[$parts[0]]->hasAssociation($parts[1]) => $aliases[$parts[0]]->getAssociationTargetClass($parts[1]),
                    default => null,
                };
                if (null !== $class && class_exists($class)) {
                    $aliases[$join->getAlias()] = $query->getEntityManager()->getClassMetadata($class);
                }
            }
        }

        return $aliases;
    }
}
