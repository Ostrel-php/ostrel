<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Fixtures\OpenApi;

use Ostrel\OpenApi\OpenApiProcessorInterface;

final class SecurityProcessor implements OpenApiProcessorInterface
{
    public function process(array $document): array
    {
        $components = \is_array($document['components'] ?? null) ? $document['components'] : [];
        $components['securitySchemes'] = ['bearer' => ['type' => 'http', 'scheme' => 'bearer']];
        $document['components'] = $components;

        return $document;
    }
}
