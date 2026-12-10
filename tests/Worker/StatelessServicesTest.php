<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Worker;

use Ostrel\Error\ProblemSource;
use Ostrel\Error\Serializer\ProblemNormalizer;
use Ostrel\Tests\Fixtures\TestKernel;
use Ostrel\View\EntityDetector;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Structural guard against state leaking between requests in worker mode (ADR 0004).
 */
final class StatelessServicesTest extends TestCase
{
    /**
     * Static properties, each a cache of data derived from the code.
     */
    private const array STATIC_CACHES = [
        ProblemSource::class.'::$attributes' => 'the #[Problem] attribute of each exception class',
    ];

    /**
     * Writable properties of services not reset between requests: set once when the service is built, or caching data derived from the code.
     */
    private const array SET_ONCE = [
        EntityDetector::class.'::$entities' => 'whether each class is a Doctrine entity',
        ProblemNormalizer::class.'::$serializer' => 'set by the Serializer when it is built',
    ];

    public function testServicesWithWritablePropertiesAreReset(): void
    {
        $checked = 0;

        // The bridge only exists with Doctrine
        $definitions = new TestKernel('profiler', false)->serviceDefinitions() + new TestKernel('doctrine', false)->serviceDefinitions();
        self::assertArrayHasKey('ostrel.doctrine.query_paginator', $definitions);
        foreach ($definitions as $id => ['class' => $class, 'reset' => $reset]) {
            if (null === $class || !str_starts_with($class, 'Ostrel\\') || str_starts_with($class, 'Ostrel\\Tests\\') || !class_exists($class)) {
                continue;
            }

            ++$checked;
            if ($reset) {
                continue;
            }

            foreach (new \ReflectionClass($class)->getProperties() as $property) {
                $name = $property->class.'::$'.$property->name;
                // Properties inherited from Symfony classes, such as route loaders, are Symfony's responsibility
                if (!str_starts_with($property->class, 'Ostrel\\') || $property->isStatic() || $property->isReadOnly() || isset(self::SET_ONCE[$name])) {
                    continue;
                }

                self::fail(\sprintf('The service "%s" has the writable property %s and is not tagged "kernel.reset": its state would leak between requests in worker mode. Make it readonly, or implement ResetInterface (ADR 0004).', $id, $name));
            }
        }

        self::assertGreaterThan(20, $checked, 'The Ostrel services were not found.');
    }

    public function testStaticPropertiesOnlyCacheCodeDerivedData(): void
    {
        $found = [];
        foreach (Finder::create()->files()->in(\dirname(__DIR__, 2).'/src')->name('*.php') as $file) {
            $class = 'Ostrel\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());
            if (!class_exists($class) && !interface_exists($class) && !trait_exists($class) && !enum_exists($class)) {
                continue;
            }

            foreach (new \ReflectionClass($class)->getProperties(\ReflectionProperty::IS_STATIC) as $property) {
                $found[] = $name = $property->class.'::$'.$property->name;
                self::assertArrayHasKey($name, self::STATIC_CACHES, \sprintf('The static property %s is not a listed cache: static state is only allowed for data derived from the code (ADR 0004).', $name));
            }
        }

        // The lists stay accurate
        self::assertEqualsCanonicalizing(array_keys(self::STATIC_CACHES), array_values(array_unique($found)));
        foreach (array_keys(self::SET_ONCE) as $name) {
            [$class, $property] = explode('::$', $name);
            self::assertTrue(property_exists($class, $property), \sprintf('%s no longer exists.', $name));
        }
    }
}
