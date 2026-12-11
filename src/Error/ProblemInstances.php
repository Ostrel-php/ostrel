<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Error;

use Symfony\Contracts\Service\ResetInterface;

/**
 * Holds the "instance" member of the problems of the current request (ADR 0010).
 *
 * The exception provides it through a public "instance" property; otherwise
 * a correlation identifier is generated, unless disabled.
 *
 * @internal
 */
final class ProblemInstances implements ResetInterface
{
    /**
     * @var \WeakMap<\Throwable, string|null>
     */
    private \WeakMap $instances;

    public function __construct(
        private readonly bool $generate = true,
    ) {
        $this->instances = new \WeakMap();
    }

    /**
     * Resolves the instance of an exception, once.
     */
    public function assign(\Throwable $exception): ?string
    {
        if (null !== $instance = $this->get($exception)) {
            return $instance;
        }

        if ($this->instances->offsetExists($exception)) {
            return null;
        }

        return $this->instances[$exception] = self::provided($exception) ?? ($this->generate ? self::uuid() : null);
    }

    /**
     * Returns the instance of an exception, or of an exception it was converted from.
     */
    public function get(\Throwable $exception): ?string
    {
        for ($current = $exception; null !== $current; $current = $current->getPrevious()) {
            if (null !== $instance = $this->instances[$current] ?? null) {
                return $instance;
            }
        }

        return null;
    }

    public function reset(): void
    {
        $this->instances = new \WeakMap();
    }

    private static function provided(\Throwable $exception): ?string
    {
        $source = ProblemSource::find($exception)[1] ?? null;
        if (null === $source || !property_exists($source, 'instance') || !(new \ReflectionProperty($source, 'instance'))->isPublic()) {
            return null;
        }

        $instance = $source->instance;

        return \is_string($instance) && '' !== $instance ? $instance : null;
    }

    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        // Version 4, variant RFC 9562
        $bytes[6] = \chr(\ord($bytes[6]) & 0x0F | 0x40);
        $bytes[8] = \chr(\ord($bytes[8]) & 0x3F | 0x80);

        return 'urn:uuid:'.vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
