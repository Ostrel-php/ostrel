<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\OpenApi;

/**
 * What the operations of one document share.
 *
 * @internal
 */
final readonly class OperationContext
{
    /**
     * @param array{'$ref': string} $problem Reference to the generic problem schema
     */
    public function __construct(
        public SchemaFactory $schemas,
        public DocBlock $docBlock,
        public array $problem,
    ) {
    }
}
