<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Maker;

use Symfony\Bundle\MakerBundle\Str;

/**
 * The classes imported by a generated file.
 *
 * @internal
 */
final class Imports
{
    /**
     * @var array<string, string> Classes, by name in the file, in lower case
     */
    private array $names;

    /**
     * @var list<string>
     */
    private array $statements = [];

    private readonly string $namespace;

    /**
     * @param string $class Full name of the class declared by the file
     */
    public function __construct(string $class)
    {
        $this->namespace = Str::getNamespace($class);
        $this->names = [strtolower(Str::getShortClassName($class)) => $class];
    }

    /**
     * @param string|null $alias Name to use when the short name is taken, the fully qualified name when null
     *
     * @return string The name to use in the file
     */
    public function add(string $class, ?string $alias = null): string
    {
        if (!str_contains($class, '\\')) {
            return '\\'.$class;
        }

        $shortName = Str::getShortClassName($class);
        foreach (null !== $alias ? [$shortName, $alias] : [$shortName] as $name) {
            $key = strtolower($name);
            if ($class === ($this->names[$key] ?? null)) {
                return $name;
            }
            if (isset($this->names[$key])) {
                continue;
            }

            $this->names[$key] = $class;
            if ($name !== $shortName) {
                $this->statements[] = $class.' as '.$name;
            } elseif (Str::getNamespace($class) !== $this->namespace) {
                $this->statements[] = $class;
            }

            return $name;
        }

        return '\\'.$class;
    }

    /**
     * Imports a namespace under an alias.
     */
    public function addNamespace(string $namespace, string $alias): void
    {
        $this->names[strtolower($alias)] = $namespace;
        $this->statements[] = $namespace.' as '.$alias;
    }

    /**
     * @return list<string>
     */
    public function statements(): array
    {
        $statements = $this->statements;
        sort($statements);

        return $statements;
    }
}
