<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Attribute;

use Symfony\Component\Routing\Attribute\DeprecatedAlias;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Symfony route restricted to a single HTTP method.
 *
 * Extending Route lets the Symfony attribute loader handle subclasses
 * without a dedicated loader. The constructor mirrors Route::__construct()
 * without $methods, plus $handler for routes declared on input DTOs
 * (ADR 0008) and $status for the view layer (ADR 0009).
 */
abstract class HttpMethodRoute extends Route
{
    /**
     * Route default marking Ostrel routes and holding their status code.
     */
    public const string STATUS_DEFAULT = '_ostrel_status';

    /**
     * Route default holding the input DTO declaring the route (ADR 0008).
     */
    public const string DTO_DEFAULT = '_ostrel_dto';

    /**
     * @param string|array<string, string>|null                 $path
     * @param array<string|\Stringable>                         $requirements
     * @param array<string, mixed>                              $options
     * @param array<string, mixed>                              $defaults
     * @param string|string[]                                   $schemes
     * @param string|string[]|null                              $env
     * @param string|DeprecatedAlias|(string|DeprecatedAlias)[] $alias
     * @param class-string|null                                 $handler      Invokable class handling a route declared on an input DTO
     */
    public function __construct(
        string|array|null $path = null,
        ?string $name = null,
        array $requirements = [],
        array $options = [],
        array $defaults = [],
        ?string $host = null,
        array|string $schemes = [],
        ?string $condition = null,
        ?int $priority = null,
        ?string $locale = null,
        ?string $format = null,
        ?bool $utf8 = null,
        ?bool $stateless = null,
        ?string $firewall = null,
        string|array|null $env = null,
        string|DeprecatedAlias|array $alias = [],
        public ?string $handler = null,
        public ?int $status = null,
    ) {
        parent::__construct(
            path: $path,
            name: $name,
            requirements: $requirements,
            options: $options,
            defaults: $defaults,
            host: $host,
            methods: [$this->method()],
            schemes: $schemes,
            condition: $condition,
            priority: $priority,
            locale: $locale,
            format: $format,
            utf8: $utf8,
            stateless: $stateless,
            firewall: $firewall,
            env: $env,
            alias: $alias,
        );

        $this->defaults[self::STATUS_DEFAULT] = $status;
    }

    abstract protected function method(): string;
}
