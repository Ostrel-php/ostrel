<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Maker;

use Symfony\Component\Console\Exception\RuntimeException;

/**
 * Adds an attribute to the source code of a class, and leaves the rest as is.
 *
 * @internal
 */
final class ClassEditor
{
    private readonly string $eol;

    public function __construct(
        private string $code,
    ) {
        $this->eol = str_contains($code, "\r\n") ? "\r\n" : "\n";
    }

    public function code(): string
    {
        return $this->code;
    }

    /**
     * Imports a class.
     *
     * @return string The name to use in the code: the fully qualified one when the short name is taken
     */
    public function import(string $class): string
    {
        $position = strrpos($class, '\\');
        $namespace = false !== $position ? substr($class, 0, $position) : '';
        $shortName = false !== $position ? substr($class, $position + 1) : $class;
        [$currentNamespace, $namespaceEnd, $uses] = $this->header();

        if (null === $currentNamespace) {
            return '\\'.$class;
        }
        if ($namespace === $currentNamespace) {
            return $shortName;
        }

        $next = null;
        foreach ($uses as [$start, $statement]) {
            if (0 === strcasecmp($statement, 'use '.$class.';')) {
                return $shortName;
            }
            if (1 === preg_match('/\b'.preg_quote($shortName, '/').'\s*[;,}]/i', $statement)) {
                return '\\'.$class;
            }
            if (null === $next && strcasecmp($statement, 'use '.$class.';') > 0) {
                $next = $start;
            }
        }
        // Would hide a class of the same namespace, or the class itself
        if (class_exists($currentNamespace.'\\'.$shortName)) {
            return '\\'.$class;
        }

        $statement = 'use '.$class.';';
        $last = $uses[array_key_last($uses) ?? -1] ?? null;
        match (true) {
            null !== $next => $this->insert($next, $statement.$this->eol),
            null !== $last => $this->insert($last[0] + \strlen($last[1]), $this->eol.$statement),
            default => $this->insert($namespaceEnd, $this->eol.$this->eol.$statement),
        };

        return $shortName;
    }

    /**
     * Adds an attribute after the existing ones.
     */
    public function addAttribute(string $attribute): void
    {
        $position = null;
        $previous = null;
        foreach (\PhpToken::tokenize($this->code) as $token) {
            if ($token->isIgnorable()) {
                continue;
            }
            if ($token->is([\T_FINAL, \T_ABSTRACT, \T_READONLY])) {
                $position ??= $token->pos;
            } elseif ($token->is(\T_CLASS) && true !== $previous?->is([\T_DOUBLE_COLON, \T_NEW])) {
                $this->insert($position ?? $token->pos, $attribute.$this->eol);

                return;
            } else {
                $position = null;
            }
            $previous = $token;
        }

        throw new RuntimeException('The file does not declare a class.');
    }

    /**
     * @return array{string|null, int, list<array{int, string}>} The namespace, the position of its end, and the positions and statements of the imports
     */
    private function header(): array
    {
        $namespace = null;
        $namespaceEnd = 0;
        $uses = [];
        $start = null;
        $keyword = null;

        foreach (\PhpToken::tokenize($this->code) as $token) {
            if ($token->is([\T_ATTRIBUTE, \T_CLASS, \T_FINAL, \T_ABSTRACT, \T_READONLY, '{']) && \T_USE !== $keyword) {
                break;
            }
            if ($token->is([\T_NAMESPACE, \T_USE])) {
                $keyword = $token->id;
                $start = $token->pos;
            } elseif ($token->is(';') && null !== $start) {
                $statement = substr($this->code, $start, $token->pos + 1 - $start);
                if (\T_USE === $keyword) {
                    $uses[] = [$start, $statement];
                } else {
                    $namespace = trim(substr($statement, \strlen('namespace'), -1));
                    $namespaceEnd = $token->pos + 1;
                }
                $start = $keyword = null;
            }
        }

        return [$namespace, $namespaceEnd, $uses];
    }

    private function insert(int $position, string $code): void
    {
        $this->code = substr_replace($this->code, $code, $position, 0);
    }
}
