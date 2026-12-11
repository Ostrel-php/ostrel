<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Fixtures\Security;

use Ostrel\Attribute\Get;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class SecuredController
{
    /**
     * @return array<string, string>
     */
    #[Get('/secured', name: 'secured')]
    #[IsGranted('ROLE_USER')]
    public function secured(): array
    {
        return ['status' => 'ok'];
    }
}
