<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Bridge\Doctrine;

use Doctrine\DBAL\Exception\DriverException;
use Doctrine\ORM\Query\Expr\OrderBy;
use Doctrine\ORM\Query\Expr\Select;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\CursorPaginator;
use Doctrine\ORM\Tools\Pagination\Exception\InvalidCursor;
use Doctrine\ORM\Tools\Pagination\OffsetPaginator;
use Doctrine\ORM\Tools\Pagination\Window;
use Ostrel\Pagination\CursorPage;
use Ostrel\Pagination\CursorPagination;
use Ostrel\Pagination\Exception\InvalidPaginationException;
use Ostrel\Pagination\Page;
use Ostrel\Pagination\Pagination;
use Ostrel\Sorting\Sort;
use Symfony\Component\ObjectMapper\ObjectMapperInterface;

/**
 * Runs the query of a collection, sorted and paginated as asked by the client (ADR 0019, ADR 0022).
 */
final readonly class QueryPaginator
{
    /**
     * SQLSTATE codes of PostgreSQL: number out of range, malformed value, invalid characters, invalid date.
     */
    private const array INVALID_CURSOR_VALUES = ['22003', '22P02', '22021', '22P05', '22007', '22008'];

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
        $query = self::prepare($query, $sort, $sortFields, $count ? 'counted' : null);

        // Joins may repeat the root entity: limiting the rows would not limit the items
        $paginator = new OffsetPaginator(fetchJoinCollection: [] !== $query->getDQLPart('join'));
        $result = $paginator->paginate($query, new Window($pagination->offset(), $pagination->limit()));

        return new Page($this->map(array_values($result->getItems()), $map), $pagination, $count ? $result->getTotalCount() : null);
    }

    /**
     * Same as paginate(), with a cursor instead of a page number: the page starts after the item the cursor points at.
     *
     * The cursor given to the client also records the order of the query: a cursor
     * built for another sort is refused rather than giving a wrong page. Rows with
     * NULL in a sorted column are skipped (ADR 0022).
     *
     * @template T of object
     *
     * @param QueryBuilder          $query      Left unchanged
     * @param class-string<T>|null  $map        Output DTO of the items, the entities are returned when null
     * @param array<string, string> $sortFields DQL paths of the sorted fields that are not those of the root entity, such as ['author' => 'a.name']
     *
     * @return ($map is null ? CursorPage<mixed> : CursorPage<T>)
     */
    public function paginateByCursor(QueryBuilder $query, CursorPagination $pagination, ?Sort $sort = null, ?string $map = null, array $sortFields = []): CursorPage
    {
        $query = self::prepare($query, $sort, $sortFields, 'paginated by cursor');
        $order = substr(hash('xxh128', implode(',', self::sortedPaths($query, true))), 0, 16);

        $position = null;
        if (null !== $pagination->cursor) {
            $decoded = json_decode(base64_decode(strtr($pagination->cursor, '-_', '+/'), true) ?: 'null', true, 2);
            if (!\is_array($decoded) || !\is_string($decoded['position'] ?? null) || ($decoded['order'] ?? null) !== $order) {
                throw new InvalidPaginationException('The cursor is invalid, or was built for another sort.');
            }
            $position = $decoded['position'];
        }

        // Joins may repeat the root entity: limiting the rows would not limit the items
        $paginator = new CursorPaginator($pagination->itemsPerPage, queryProducesDuplicates: [] !== $query->getDQLPart('join'));
        try {
            // A tampered cursor fails the query: it must leave an open transaction usable
            $result = Savepoint::run($query->getEntityManager()->getConnection(), static fn () => $paginator->paginate($query, $position));
        } catch (InvalidCursor $exception) {
            throw new InvalidPaginationException('The cursor is invalid, or was built for another sort.', $exception);
        } catch (DriverException $exception) {
            // A tampered cursor holds a value the database refuses for the sorted column
            if (null === $position || !\in_array($exception->getSQLState(), self::INVALID_CURSOR_VALUES, true)) {
                throw $exception;
            }

            throw new InvalidPaginationException('The cursor is invalid, or was built for another sort.', $exception);
        }

        $cursor = static fn (string $position): string => rtrim(strtr(base64_encode(json_encode(['order' => $order, 'position' => $position], \JSON_THROW_ON_ERROR)), '+/', '-_'), '=');

        return new CursorPage(
            $this->map($result->getItems(), $map),
            $pagination,
            [] !== $result->getItems() && $result->hasNextPage() ? $cursor($result->getNextCursorAsString()) : null,
            [] !== $result->getItems() && $result->hasPreviousPage() ? $cursor($result->getPreviousCursorAsString()) : null,
        );
    }

    /**
     * A sorted copy of the query.
     *
     * @param array<string, string> $sortFields
     * @param string|null           $needsRoot  Why Doctrine needs the root entity in the results: to count them, or to build a cursor
     */
    private static function prepare(QueryBuilder $query, ?Sort $sort, array $sortFields, ?string $needsRoot): QueryBuilder
    {
        $query = clone $query;
        $root = RootEntity::of($query);
        if (null !== $needsRoot && !self::selects($query, $root->alias)) {
            throw new \LogicException(\sprintf('The query must select its root entity "%s" to be %s%s.', $root->alias, $needsRoot, 'counted' === $needsRoot ? ': select it, or pass "count: false"' : ''));
        }
        self::sort($query, $root, $sort ?? new Sort(), $sortFields);

        return $query;
    }

    /**
     * @param list<mixed>       $items
     * @param class-string|null $map
     *
     * @return list<mixed>
     */
    private function map(array $items, ?string $map): array
    {
        if (null === $map) {
            return $items;
        }

        return array_map(fn (mixed $item): object => \is_object($item)
            ? $this->objectMapper->map($item, $map)
            : throw new \LogicException(\sprintf('The query must only select entities to map them to "%s", %s found.', $map, get_debug_type($item))), $items);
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
     * The paths already sorted by the query, with their direction when asked.
     *
     * @return list<string>
     */
    private static function sortedPaths(QueryBuilder $query, bool $directions = false): array
    {
        $paths = [];
        $orders = $query->getDQLPart('orderBy');
        foreach (\is_array($orders) ? $orders : [] as $order) {
            foreach ($order instanceof OrderBy ? $order->getParts() : [] as $part) {
                $paths[] = $directions ? (string) $part : preg_replace('/\s+(ASC|DESC)$/i', '', (string) $part) ?? '';
            }
        }

        return $paths;
    }
}
