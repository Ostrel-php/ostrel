<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace App\Controller;

use Ostrel\Attribute\Get;
use Symfony\Component\HttpFoundation\JsonResponse;

final class HealthController
{
    /**
     * Health requests served by this PHP process: always 1 in classic mode,
     * growing in worker mode, where the kernel stays in memory (ADR 0004).
     */
    private static int $served = 0;

    #[Get('/health', name: 'health')]
    public function __invoke(): JsonResponse
    {
        return new JsonResponse([
            'status' => 'ok',
            'php' => \PHP_VERSION,
            'sapi' => \PHP_SAPI,
            'served' => ++self::$served,
        ]);
    }
}
