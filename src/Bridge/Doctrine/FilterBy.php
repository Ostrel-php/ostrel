<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Bridge\Doctrine;

/**
 * Sets how QueryFilter applies a property of a filter DTO (ADR 0019).
 */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final readonly class FilterBy
{
    /**
     * @param string|null $field Field of the root entity, or DQL path such as "a.name", the name of the property when null
     * @param bool        $apply Whether QueryFilter applies the property, false to leave it to the application
     */
    public function __construct(
        public FilterOperator $operator = FilterOperator::Equal,
        public ?string $field = null,
        public bool $apply = true,
    ) {
    }
}
