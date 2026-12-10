<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Error;

use Ostrel\Attribute\Problem;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Finds the #[Problem] attribute describing an exception.
 *
 * @internal
 */
final class ProblemSource
{
    /**
     * Only holds what the code declares, so it is safe across requests in worker mode.
     *
     * @var array<class-string, Problem|false>
     */
    private static array $attributes = [];

    /**
     * Looks at the exception, then at the exception it was converted from
     * when it is an HTTP exception (status mapping).
     *
     * @return array{Problem, \Throwable}|null The attribute and the exception carrying it
     */
    public static function find(\Throwable $exception): ?array
    {
        if (null !== $problem = self::attribute($exception::class)) {
            return [$problem, $exception];
        }

        $previous = $exception->getPrevious();
        if ($exception instanceof HttpExceptionInterface && null !== $previous && null !== $problem = self::attribute($previous::class)) {
            return [$problem, $previous];
        }

        return null;
    }

    /**
     * @param class-string $class
     */
    public static function attribute(string $class): ?Problem
    {
        if (!isset(self::$attributes[$class])) {
            self::$attributes[$class] = false;
            for ($reflection = new \ReflectionClass($class); false !== $reflection; $reflection = $reflection->getParentClass()) {
                if (null !== $attribute = $reflection->getAttributes(Problem::class)[0] ?? null) {
                    self::$attributes[$class] = $attribute->newInstance();
                    break;
                }
            }
        }

        return self::$attributes[$class] ?: null;
    }
}
