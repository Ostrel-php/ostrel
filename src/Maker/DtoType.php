<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Maker;

/**
 * The kinds of DTO written by the maker commands (ADR 0017).
 *
 * @internal
 */
enum DtoType: string
{
    case Input = 'input';
    /** Payload of a partial update (ADR 0018). */
    case Partial = 'partial';
    case Output = 'output';
    /** Query of a collection (ADR 0013). */
    case Filter = 'filter';
}
