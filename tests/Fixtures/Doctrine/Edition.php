<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Fixtures\Doctrine;

use Doctrine\ORM\Mapping as ORM;

/**
 * An entity with a composite identifier.
 */
#[ORM\Entity]
class Edition
{
    public function __construct(
        #[ORM\Id, ORM\Column]
        public string $isbn,
        #[ORM\Id, ORM\Column]
        public int $number,
    ) {
    }
}
