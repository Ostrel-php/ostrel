<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Error;

use Symfony\Component\HttpFoundation\Request;

/**
 * Tells whether a request gets problem responses (ADR 0010).
 *
 * @internal
 */
final readonly class ProblemScope
{
    /**
     * @param list<string> $paths Regular expressions matched against the path; every request when empty
     */
    public function __construct(
        private array $paths = [],
    ) {
    }

    public function matches(Request $request): bool
    {
        if ([] === $this->paths) {
            return true;
        }

        foreach ($this->paths as $path) {
            if (1 === preg_match('{'.$path.'}', $request->getPathInfo())) {
                return true;
            }
        }

        return false;
    }
}
