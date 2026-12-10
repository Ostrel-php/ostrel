<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\View\Serializer;

use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Refuses to serialize Doctrine entities on Ostrel routes (ADR 0009).
 *
 * Only acts when the serialization context carries CONTEXT_KEY, set by the
 * Ostrel view layer. Registered before the other normalizers, it also
 * catches entities nested in DTOs.
 */
final class EntityGuardNormalizer implements NormalizerInterface
{
    public const string CONTEXT_KEY = 'ostrel_entity_guard';

    private const string ENTITY_ATTRIBUTE = 'Doctrine\ORM\Mapping\Entity';

    /**
     * Only holds what the code declares, so it is safe across requests in worker mode.
     *
     * @var array<class-string, bool>
     */
    private static array $entities = [];

    public function normalize(mixed $data, ?string $format = null, array $context = []): never
    {
        throw new \LogicException(\sprintf('The Doctrine entity "%s" cannot be serialized by an Ostrel route. Return an output DTO, or declare one with #[Serialize(map: ...)].', get_debug_type($data)));
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return true === ($context[self::CONTEXT_KEY] ?? false) && \is_object($data) && self::isEntity($data::class);
    }

    public function getSupportedTypes(?string $format): array
    {
        // Depends on the context: not cacheable
        return ['object' => false];
    }

    /**
     * @param class-string $class
     */
    private static function isEntity(string $class): bool
    {
        if (isset(self::$entities[$class])) {
            return self::$entities[$class];
        }

        // Doctrine proxies extend the entity class
        for ($reflection = new \ReflectionClass($class); false !== $reflection; $reflection = $reflection->getParentClass()) {
            if ([] !== $reflection->getAttributes(self::ENTITY_ATTRIBUTE)) {
                return self::$entities[$class] = true;
            }
        }

        return self::$entities[$class] = false;
    }
}
