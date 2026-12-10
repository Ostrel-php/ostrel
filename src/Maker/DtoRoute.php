<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Maker;

use Ostrel\Attribute\HttpMethodRoute;

/**
 * A route declared on a generated DTO (ADR 0008).
 *
 * @internal
 */
final readonly class DtoRoute
{
    /**
     * @param class-string<HttpMethodRoute> $attribute
     * @param string                        $handler   Full name of the handler
     * @param string                        $arguments Code of the other arguments of the attribute
     */
    public function __construct(
        public string $attribute,
        public string $path,
        public string $handler,
        public string $arguments = '',
    ) {
    }

    public function code(Imports $imports): string
    {
        return \sprintf(
            '#[%s(%s, handler: %s::class%s)]',
            $imports->add($this->attribute),
            RoutePath::code($this->path),
            $imports->add($this->handler),
            '' !== $this->arguments ? ', '.$this->arguments : '',
        );
    }
}
