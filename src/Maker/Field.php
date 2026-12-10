<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Maker;

/**
 * A property to write in a DTO.
 *
 * @internal
 */
final readonly class Field
{
    /**
     * @param string      $type     A builtin type, or the name of a class
     * @param int|null    $length   Maximum length of a string
     * @param string|null $itemType PHPDoc type of an array
     */
    public function __construct(
        public string $name,
        public string $type,
        public bool $nullable = false,
        public ?int $length = null,
        public ?string $itemType = null,
    ) {
    }

    /**
     * Whether a type can be written in a DTO: scalars, arrays, and the classes serialized as scalars.
     */
    public static function supports(string $type): bool
    {
        if (\in_array($type, ['string', 'int', 'float', 'bool', 'array'], true)) {
            return true;
        }

        // Symfony UIDs, without depending on the component
        return array_any(
            [\DateTimeInterface::class, \DateTimeZone::class, \DateInterval::class, \BackedEnum::class, 'Symfony\Component\Uid\AbstractUid'],
            static fn (string $supported): bool => is_a($type, $supported, true),
        );
    }
}
