<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Maker;

/**
 * The operations of a generated CRUD (ADR 0017).
 *
 * @internal
 */
enum CrudOperation: string
{
    case List = 'list';
    case Show = 'show';
    case Create = 'create';
    case Replace = 'replace';
    case Update = 'update';
    case Delete = 'delete';

    /**
     * Whether the operation maps an input DTO or a filter, on which its route can be declared.
     */
    public function hasDto(): bool
    {
        return self::Show !== $this && self::Delete !== $this;
    }
}
