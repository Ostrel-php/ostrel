<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Attribute;

use Ostrel\Sorting\Sort;
use Symfony\Component\Routing\Attribute\DeprecatedAlias;

/**
 * GET route returning a collection, paginated by default (ADR 0011).
 *
 * The constructor mirrors HttpMethodRoute::__construct(), plus the settings
 * of the collection: pagination (ADR 0011) and sorting (ADR 0013).
 */
#[\Attribute(\Attribute::IS_REPEATABLE | \Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD)]
final class GetList extends HttpMethodRoute
{
    /**
     * Route default marking collection routes and holding their settings.
     */
    public const string LIST_DEFAULT = '_ostrel_list';

    /**
     * @param string|array<string, string>|null                 $path
     * @param array<string|\Stringable>                         $requirements
     * @param array<string, mixed>                              $options
     * @param array<string, mixed>                              $defaults
     * @param string|string[]                                   $schemes
     * @param string|string[]|null                              $env
     * @param string|DeprecatedAlias|(string|DeprecatedAlias)[] $alias
     * @param class-string|null                                 $handler      Invokable class handling a route declared on an input DTO
     * @param int|null                                          $status       Status code of the response, see ADR 0009
     * @param bool|'cursor'                                     $pagination   Whether the collection is paginated, by page number or by cursor (ADR 0022)
     * @param int|null                                          $itemsPerPage Default page size of the route, the global setting when null
     * @param list<string>                                      $sortable     Fields the client may sort on, see ADR 0013
     * @param string|null                                       $defaultSort  Sort order when the client gives none, such as "-publishedAt,title"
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
        ?string $handler = null,
        ?int $status = null,
        public bool|string $pagination = true,
        public ?int $itemsPerPage = null,
        public array $sortable = [],
        public ?string $defaultSort = null,
    ) {
        // For callers without static analysis
        if (\is_string($pagination) && 'cursor' !== $pagination) { // @phpstan-ignore booleanAnd.alwaysFalse, notIdentical.alwaysFalse
            throw new \InvalidArgumentException(\sprintf('The pagination of a #[GetList] route must be true, false or "cursor", "%s" given.', $pagination));
        }

        if (null !== $itemsPerPage && $itemsPerPage < 1) {
            throw new \InvalidArgumentException(\sprintf('The page size of a #[GetList] route must be a positive integer, %d given.', $itemsPerPage));
        }

        foreach ($sortable as $field) {
            if (1 !== preg_match('/^[^,\-][^,]*$/', $field)) {
                throw new \InvalidArgumentException(\sprintf('The sortable field "%s" of a #[GetList] route must not be empty, start with "-" or contain ",".', $field));
            }
        }

        if (null !== $defaultSort) {
            try {
                Sort::fromString($defaultSort, $sortable);
            } catch (\InvalidArgumentException $exception) {
                throw new \InvalidArgumentException(\sprintf('The default sort of a #[GetList] route must only use its sortable fields: %s', $exception->getMessage()), previous: $exception);
            }
        }

        parent::__construct(
            path: $path,
            name: $name,
            requirements: $requirements,
            options: $options,
            defaults: $defaults,
            host: $host,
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
            handler: $handler,
            status: $status,
        );

        $this->defaults[self::LIST_DEFAULT] = [
            'pagination' => $pagination,
            'itemsPerPage' => $itemsPerPage,
            'sortable' => $sortable,
            'defaultSort' => $defaultSort,
        ];
    }

    protected function method(): string
    {
        return 'GET';
    }
}
