<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Bridge\Doctrine;

use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\QueryBuilder;

/**
 * The entity selected by a query.
 *
 * @internal
 */
final readonly class RootEntity
{
    /**
     * @param ClassMetadata<object> $metadata
     */
    private function __construct(
        public string $alias,
        public ClassMetadata $metadata,
    ) {
    }

    public static function of(QueryBuilder $query): self
    {
        $aliases = $query->getRootAliases();
        $entities = $query->getRootEntities();
        if (1 !== \count($aliases) || 1 !== \count($entities)) {
            throw new \LogicException(\sprintf('The query must have a single root entity, %d found.', \count($aliases)));
        }

        return new self($aliases[0], $query->getEntityManager()->getClassMetadata($entities[0]));
    }

    public function identifier(): string
    {
        $identifiers = $this->metadata->getIdentifierFieldNames();
        if (1 !== \count($identifiers)) {
            throw new \LogicException(\sprintf('The entity "%s" must have a single identifier.', $this->metadata->name));
        }

        return $identifiers[0];
    }
}
