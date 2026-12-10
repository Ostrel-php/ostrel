<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\View;

use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Id;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Tells Doctrine entities from other classes.
 *
 * Relies on the Doctrine metadata, whatever the mapping (ADR 0019). Without
 * DoctrineBundle, only knows the entities mapped with attributes (ADR 0009).
 *
 * @internal
 */
final class EntityDetector
{
    /**
     * Only holds what the code and the mapping declare, so it is safe across requests in worker mode.
     *
     * @var array<class-string, bool>
     */
    private array $entities = [];

    public function __construct(
        private readonly ?ManagerRegistry $registry = null,
    ) {
    }

    /**
     * @param class-string $class
     */
    public function isEntity(string $class): bool
    {
        return $this->entities[$class] ??= self::hasAttribute($class) || null !== $this->registry?->getManagerForClass($class);
    }

    /**
     * The name of the identifier of an entity, null when it is composite or unknown.
     *
     * @param class-string $class
     */
    public function identifier(string $class): ?string
    {
        $metadata = $this->registry?->getManagerForClass($class)?->getClassMetadata($class);
        $identifiers = $metadata?->getIdentifierFieldNames() ?? array_values(array_map(
            static fn (\ReflectionProperty $property): string => $property->name,
            array_filter((new \ReflectionClass($class))->getProperties(), static fn (\ReflectionProperty $property): bool => [] !== $property->getAttributes(Id::class)),
        ));

        return 1 === \count($identifiers) ? $identifiers[0] : null;
    }

    /**
     * @param class-string $class
     */
    private static function hasAttribute(string $class): bool
    {
        // Doctrine proxies extend the entity class
        for ($reflection = new \ReflectionClass($class); false !== $reflection; $reflection = $reflection->getParentClass()) {
            if ([] !== $reflection->getAttributes(Entity::class)) {
                return true;
            }
        }

        return false;
    }
}
