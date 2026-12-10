<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Attribute;

/**
 * Declares the RFC 9457 problem type of an exception (ADR 0010).
 *
 * The message of the exception is exposed as "detail" and its public
 * properties as extension members, except "instance" which fills the
 * member of the same name. Inherited by subclasses.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class Problem
{
    /**
     * @param string|null $type   URI identifying the problem type, "about:blank" when null
     * @param string|null $title  Short summary of the problem type, the reason phrase of the status code when null
     * @param int|null    $status HTTP status code; "framework.exceptions" takes precedence
     */
    public function __construct(
        public ?string $type = null,
        public ?string $title = null,
        public ?int $status = null,
    ) {
    }
}
