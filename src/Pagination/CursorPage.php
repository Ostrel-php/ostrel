<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Pagination;

/**
 * One page of a collection, returned by cursor #[GetList] routes (ADR 0022).
 *
 * The cursors are opaque positions, given back by the client to get the
 * next or previous page.
 *
 * @template-covariant T
 *
 * @implements \IteratorAggregate<int, T>
 */
final readonly class CursorPage implements \IteratorAggregate, \Countable
{
    /**
     * @var list<T>
     */
    public array $items;

    /**
     * @param iterable<T> $items
     * @param string|null $next     Cursor of the next page, null when this one is the last
     * @param string|null $previous Cursor of the previous page, null when this one is the first
     */
    public function __construct(
        iterable $items,
        public CursorPagination $pagination,
        public ?string $next = null,
        public ?string $previous = null,
    ) {
        if ('' === $next || '' === $previous) {
            throw new \InvalidArgumentException('A cursor cannot be empty: use null when there is no such page.');
        }

        $this->items = \is_array($items) ? array_values($items) : iterator_to_array($items, false);
    }

    /**
     * Same page with other items, such as output DTOs built from entities.
     *
     * @template U
     *
     * @param iterable<U> $items
     *
     * @return self<U>
     */
    #[\NoDiscard]
    public function withItems(iterable $items): self
    {
        return new self($items, $this->pagination, $this->next, $this->previous);
    }

    /**
     * @return \Iterator<int, T>
     */
    public function getIterator(): \Iterator
    {
        return new \ArrayIterator($this->items);
    }

    public function count(): int
    {
        return \count($this->items);
    }
}
