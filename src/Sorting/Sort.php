<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Sorting;

/**
 * Sort order requested by the client, resolved from the query string (ADR 0013).
 *
 * @implements \IteratorAggregate<int, SortField>
 */
final readonly class Sort implements \IteratorAggregate, \Countable
{
    /**
     * @var list<SortField>
     */
    public array $fields;

    public function __construct(SortField ...$fields)
    {
        $this->fields = array_values($fields);
    }

    /**
     * Parses the JSON:API syntax: comma-separated fields, "-" for descending.
     *
     * @param list<string> $sortable
     *
     * @throws \InvalidArgumentException When the value is malformed or uses a field that is not sortable
     */
    public static function fromString(string $value, array $sortable): self
    {
        $fields = [];
        foreach (explode(',', $value) as $item) {
            $descending = str_starts_with($item, '-');
            $field = $descending ? substr($item, 1) : $item;

            if ('' === $field) {
                throw new \InvalidArgumentException(\sprintf('The sort "%s" is malformed.', $value));
            }
            if (!\in_array($field, $sortable, true)) {
                throw new \InvalidArgumentException(\sprintf('The field "%s" is not sortable.', $field));
            }
            if (isset($fields[$field])) {
                throw new \InvalidArgumentException(\sprintf('The field "%s" is given more than once.', $field));
            }

            $fields[$field] = new SortField($field, $descending ? \SortDirection::Descending : \SortDirection::Ascending);
        }

        return new self(...array_values($fields));
    }

    /**
     * Direction of a field, null when the sort does not use it.
     */
    public function direction(string $field): ?\SortDirection
    {
        foreach ($this->fields as $sortField) {
            if ($field === $sortField->field) {
                return $sortField->direction;
            }
        }

        return null;
    }

    public function isEmpty(): bool
    {
        return [] === $this->fields;
    }

    /**
     * @return \ArrayIterator<int, SortField>
     */
    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->fields);
    }

    public function count(): int
    {
        return \count($this->fields);
    }
}
