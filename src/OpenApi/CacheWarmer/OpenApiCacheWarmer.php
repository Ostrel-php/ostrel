<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\OpenApi\CacheWarmer;

use Ostrel\OpenApi\OpenApiDocument;
use Symfony\Component\HttpKernel\CacheWarmer\CacheWarmerInterface;

/**
 * Builds the OpenAPI document at cache warmup, so that requests never do (ADR 0014).
 *
 * @internal
 */
final readonly class OpenApiCacheWarmer implements CacheWarmerInterface
{
    public function __construct(
        private OpenApiDocument $document,
    ) {
    }

    public function isOptional(): bool
    {
        return true;
    }

    /**
     * @return list<string>
     */
    public function warmUp(string $cacheDir, ?string $buildDir = null): array
    {
        $this->document->warmUp($cacheDir);

        return [];
    }
}
