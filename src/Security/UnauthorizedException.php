<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Security;

use Ostrel\Attribute\Problem;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

/**
 * Missing or invalid credentials, answered as a 401 problem (ADR 0024).
 *
 * Its status is declared, so that #[ApiDoc(problems: [...])] can list it.
 */
#[Problem(status: 401)]
final class UnauthorizedException extends UnauthorizedHttpException
{
}
