<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Error;

use Monolog\Level;
use Monolog\LogRecord;
use Ostrel\Error\Monolog\ProblemInstanceProcessor;
use Ostrel\Error\ProblemInstances;
use Ostrel\Tests\Fixtures\Error\OutOfStock;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class ProblemInstancesTest extends TestCase
{
    public function testInstanceIsResolvedOnce(): void
    {
        $instances = new ProblemInstances();
        $exception = new \RuntimeException();

        $instance = $instances->assign($exception);

        self::assertNotNull($instance);
        self::assertSame($instance, $instances->assign($exception));
        self::assertNotSame($instance, $instances->assign(new \RuntimeException()));
    }

    public function testInstanceIsFoundFromAConvertedException(): void
    {
        $instances = new ProblemInstances();
        $exception = new \RuntimeException();
        $instance = $instances->assign($exception);

        self::assertSame($instance, $instances->get(new HttpException(409, previous: $exception)));
    }

    public function testResetForgetsTheInstances(): void
    {
        $instances = new ProblemInstances();
        $exception = new \RuntimeException();
        $instances->assign($exception);

        $instances->reset();

        self::assertNull($instances->get($exception));
    }

    public function testGenerationCanBeDisabled(): void
    {
        $instances = new ProblemInstances(false);

        self::assertNull($instances->assign(new \RuntimeException()));
        self::assertSame('/orders/42', $instances->assign(new OutOfStock('B-42', '/orders/42')));
    }

    public function testProcessorAddsTheInstanceToTheLogRecordOfTheException(): void
    {
        $instances = new ProblemInstances();
        $exception = new \RuntimeException();
        $instance = $instances->assign($exception);
        $processor = new ProblemInstanceProcessor($instances);

        $record = $processor(new LogRecord(new \DateTimeImmutable(), 'request', Level::Critical, 'Uncaught exception', ['exception' => $exception]));
        $unrelated = $processor(new LogRecord(new \DateTimeImmutable(), 'request', Level::Critical, 'Uncaught exception', ['exception' => new \LogicException()]));

        self::assertSame($instance, $record->extra[ProblemInstanceProcessor::EXTRA_KEY]);
        self::assertArrayNotHasKey(ProblemInstanceProcessor::EXTRA_KEY, $unrelated->extra);
    }
}
