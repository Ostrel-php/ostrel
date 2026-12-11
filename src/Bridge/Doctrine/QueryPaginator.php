<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Bridge\Doctrine;

use Doctrine\ORM\Query\Expr\OrderBy;
use Doctrine\ORM\Query\Expr\Select;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\OffsetPaginator;
use Doctrine\ORM\Tools\Pagination\Window;
use Ostrel\Pagination\Page;
use Ostrel\Pagination\Pagination;
use Ostrel\Sorting\Sort;
use Symfony\Component\ObjectMapper\ObjectMapperInterface;

/**
 * Runs the query of a collection, sorted and paginated as asked by the client (ADR 0019).
 */
final readonly class QueryPaginator
{
    public function __construct(
        private ObjectMapperInterface $objectMapper,
    ) {
    }

    /**
     * The sort is added after the order of the query, if any, and ends with the
     * identifier: pages do not overlap when sorted values are equal.
     *
     * @template T of object
     *
     * @param QueryBuilder          $query      Left unchanged
     * @param class-string<T>|null  $map        Output DTO of the items, the entities are returned when null
     * @param array<string, string> $sortFields DQL paths of the sorted fields that are not those of the root entity, such as ['author' => 'a.name']
     * @param bool                  $count      Whether to count the items, see the partial pagination of ADR 0011
     *
     * @return ($map is null ? Page<mixed> : Page<T>)
     */
    public function paginate(QueryBuilder $query, Pagination $pagination, ?Sort $sort = null, ?string $map = null, array $sortFields = [], bool $count = true): Page
    {
        $query = clone $query;
        $root = RootEntity::of($query);
        if (!self::selects($query, $root->alias)) {
            throw new \LogicException(\sprintf('The query must select its root entity "%s" to be paginated.', $root->alias));
        }
        self::sort($query, $root, $sort ?? new Sort(), $sortFields);

        // Joins may repeat the root entity: limiting the rows would not limit the items
        $paginator = new OffsetPaginator(fetchJoinCollection: [] !== $query->getDQLPart('join'));
        $result = $paginator->paginate($query, new Window($pagination->offset(), $pagination->limit()));

        $items = $result->getItems();
        if (null !== $map) {
            $items = array_map(fn (mixed $item): object => \is_object($item)
                ? $this->objectMapper->map($item, $map)
                : throw new \LogicException(\sprintf('The query must only select entities to map them to "%s", %s found.', $map, get_debug_type($item))), $items);
        }

        return new Page($items, $pagination, $count ? $result->getTotalCount() : null);
    }

    /**
     * @param array<string, string> $sortFields
     */
    private static function sort(QueryBuilder $query, RootEntity $root, Sort $sort, array $sortFields): void
    {
        $sorted = self::sortedPaths($query);
        foreach ($sort as $field) {
            $path = $sortFields[$field->field] ?? $root->alias.'.'.$field->field;
            $query->addOrderBy($path, $field->direction);
            $sorted[] = $path;
        }

        $identifier = $root->alias.'.'.$root->identifier();
        if (!\in_array($identifier, $sorted, true)) {
            $query->addOrderBy($identifier, \SortDirection::Ascending);
        }
    }

    /**
     * Whether the query selects the entity of an alias: the paginator needs its identifier.
     */
    private static function selects(QueryBuilder $query, string $alias): bool
    {
        $selects = $query->getDQLPart('select');
        foreach (\is_array($selects) ? $selects : [] as $select) {
            foreach ($select instanceof Select ? $select->getParts() : [] as $part) {
                foreach (explode(',', (string) $part) as $expression) {
                    if ($alias === trim($expression)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * The paths already sorted by the query.
     *
     * @return list<string>
     */
    private static function sortedPaths(QueryBuilder $query): array
    {
        $paths = [];
        $orders = $query->getDQLPart('orderBy');
        foreach (\is_array($orders) ? $orders : [] as $order) {
            foreach ($order instanceof OrderBy ? $order->getParts() : [] as $part) {
                $paths[] = preg_replace('/\s+(ASC|DESC)$/i', '', (string) $part) ?? '';
            }
        }

        return $paths;
    }
}
