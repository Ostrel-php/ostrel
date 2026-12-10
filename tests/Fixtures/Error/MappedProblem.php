<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Fixtures\Error;

use Ostrel\Attribute\Problem;

/**
 * Mapped to 418 in "framework.exceptions", which takes precedence.
 */
#[Problem(status: 409)]
final class MappedProblem extends \RuntimeException
{
}
