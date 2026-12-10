<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests;

use Ostrel\OstrelBundle;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class OstrelBundleTest extends KernelTestCase
{
    public function testBundleIsRegisteredInTheKernel(): void
    {
        $kernel = self::bootKernel();

        self::assertInstanceOf(OstrelBundle::class, $kernel->getBundle('OstrelBundle'));
    }
}
