<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Pagination\Exception;

use Ostrel\Attribute\Problem;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * A pagination query parameter is not a positive integer.
 *
 * @internal
 */
#[Problem]
final class InvalidPaginationException extends BadRequestHttpException
{
}
