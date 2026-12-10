<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\OpenApi;

/**
 * Changes the generated OpenAPI document (ADR 0014), for what the code
 * cannot express: security schemes, servers, examples, extra routes.
 *
 * Autoconfigured; processors run by decreasing priority of their
 * "ostrel.openapi.processor" tag, when the document is built (cache warmup).
 */
interface OpenApiProcessorInterface
{
    public const string TAG = 'ostrel.openapi.processor';

    /**
     * @param array<string, mixed> $document The document; empty JSON objects are \stdClass instances
     *
     * @return array<string, mixed>
     */
    public function process(array $document): array;
}
