<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Error\Monolog;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;
use Ostrel\Error\ProblemInstances;

/**
 * Adds the problem instance to the log record of an exception, so that a
 * correlation identifier given to a client can be found in the logs (ADR 0010).
 *
 * @internal
 */
final readonly class ProblemInstanceProcessor implements ProcessorInterface
{
    public const string EXTRA_KEY = 'problem_instance';

    public function __construct(
        private ProblemInstances $instances,
    ) {
    }

    public function __invoke(LogRecord $record): LogRecord
    {
        $exception = $record->context['exception'] ?? null;
        if (!$exception instanceof \Throwable || null === $instance = $this->instances->get($exception)) {
            return $record;
        }

        return $record->with(extra: [self::EXTRA_KEY => $instance] + $record->extra);
    }
}
