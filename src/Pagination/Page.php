<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Pagination;

/**
 * One page of a collection, returned by paginated #[GetList] routes (ADR 0011).
 *
 * Without a total (partial pagination), no count query is needed: the next
 * page is assumed to exist when this one is full.
 *
 * @template-covariant T
 *
 * @implements \IteratorAggregate<int, T>
 */
final readonly class Page implements \IteratorAggregate, \Countable
{
    /**
     * @var list<T>
     */
    public array $items;

    /**
     * @param iterable<T> $items
     */
    public function __construct(
        iterable $items,
        public Pagination $pagination,
        public ?int $totalItems = null,
    ) {
        if (null !== $totalItems && $totalItems < 0) {
            throw new \InvalidArgumentException(\sprintf('The total number of items cannot be negative, %d given.', $totalItems));
        }

        $this->items = \is_array($items) ? array_values($items) : iterator_to_array($items, false);
    }

    /**
     * Slices a list held in memory.
     *
     * @template U
     *
     * @param array<U> $items
     *
     * @return self<U>
     */
    public static function fromArray(array $items, Pagination $pagination): self
    {
        return new self(\array_slice(array_values($items), $pagination->offset(), $pagination->limit()), $pagination, \count($items));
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
        return new self($items, $this->pagination, $this->totalItems);
    }

    /**
     * Number of pages, null without a total.
     */
    public function totalPages(): ?int
    {
        return null === $this->totalItems ? null : max(1, (int) ceil($this->totalItems / $this->pagination->itemsPerPage));
    }

    public function hasPrevious(): bool
    {
        return $this->pagination->page > 1;
    }

    public function hasNext(): bool
    {
        $totalPages = $this->totalPages();

        return null === $totalPages ? \count($this->items) >= $this->pagination->itemsPerPage : $this->pagination->page < $totalPages;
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
