<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Bridge\Doctrine;

/**
 * How a filter property is compared with its field (ADR 0019).
 */
enum FilterOperator
{
    /** Equality, or "IN" for a list. */
    case Equal;
    case GreaterThan;
    case GreaterThanOrEqual;
    case LessThan;
    case LessThanOrEqual;
    /** The field contains the text, whatever the case. */
    case Contains;
    /** The field starts with the text, whatever the case. */
    case StartsWith;

    /**
     * @internal
     */
    public function isText(): bool
    {
        return self::Contains === $this || self::StartsWith === $this;
    }

    /**
     * @internal
     */
    public function symbol(): string
    {
        return match ($this) {
            self::Equal => '=',
            self::GreaterThan => '>',
            self::GreaterThanOrEqual => '>=',
            self::LessThan => '<',
            self::LessThanOrEqual => '<=',
            self::Contains, self::StartsWith => 'LIKE',
        };
    }
}
