<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Sorting\Exception;

use Ostrel\Attribute\Problem;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * The sort parameter is invalid or not supported by the route.
 *
 * @internal
 */
#[Problem]
final class InvalidSortException extends BadRequestHttpException
{
}
