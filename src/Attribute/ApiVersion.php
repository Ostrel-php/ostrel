<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Attribute;

/**
 * Serves the routes of a controller, of a controller method or of an input DTO in one or more API versions (ADR 0023).
 *
 * Versioning is only enabled where this attribute is found: each route gets
 * the "/v{version}" prefix, and each version its own OpenAPI document.
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD)]
final readonly class ApiVersion
{
    /**
     * @var non-empty-list<string>
     */
    public array $versions;

    public function __construct(string $version, string ...$versions)
    {
        $versions = array_values(array_unique([$version, ...$versions]));
        foreach ($versions as $item) {
            if (1 !== preg_match('/^[A-Za-z0-9._-]+$/', $item)) {
                throw new \InvalidArgumentException(\sprintf('The API version "%s" must only contain letters, digits, ".", "_" or "-".', $item));
            }
        }

        $this->versions = $versions;
    }
}
