<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\View\Exception;

use Ostrel\Attribute\Problem;
use Symfony\Component\HttpKernel\Exception\NotAcceptableHttpException;

/**
 * No format enabled in the view layer is acceptable to the client.
 *
 * @internal
 */
#[Problem]
final class NotAcceptableFormatException extends NotAcceptableHttpException
{
}
