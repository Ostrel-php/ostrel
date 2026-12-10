<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Bridge\Doctrine;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Types\Types;

/**
 * The values that a column cannot hold, and that PostgreSQL refuses to compare with it.
 *
 * Such a value sent by a client would be a database error, so a 500. Other
 * databases compare it without an error.
 *
 * @internal
 */
final class ColumnLimits
{
    private const array INTEGERS = [Types::SMALLINT => 32767, Types::INTEGER => 2147483647];

    /**
     * Whether a value is under (-1) or over (1) the range of an integer column, 0 otherwise.
     */
    public static function compare(AbstractPlatform $platform, ?string $type, mixed $value): int
    {
        $max = self::INTEGERS[$type ?? ''] ?? null;
        if (!$platform instanceof PostgreSQLPlatform || null === $max || !\is_int($value)) {
            return 0;
        }

        return match (true) {
            $value > $max => 1,
            $value < -$max - 1 => -1,
            default => 0,
        };
    }

    /**
     * Whether a text can be stored: PostgreSQL refuses null characters and invalid UTF-8.
     */
    public static function acceptsText(AbstractPlatform $platform, string $text): bool
    {
        return !$platform instanceof PostgreSQLPlatform || (!str_contains($text, "\0") && 1 === preg_match('//u', $text));
    }
}
