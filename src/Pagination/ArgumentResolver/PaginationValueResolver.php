<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Pagination\ArgumentResolver;

use Ostrel\Attribute\GetList;
use Ostrel\Pagination\CursorPagination;
use Ostrel\Pagination\Exception\InvalidPaginationException;
use Ostrel\Pagination\Pagination;
use Ostrel\Pagination\PaginationSettings;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

/**
 * Resolves the Pagination and CursorPagination arguments of paginated #[GetList] routes (ADR 0011, ADR 0022).
 *
 * @internal
 */
final readonly class PaginationValueResolver implements ValueResolverInterface
{
    /**
     * Request attribute holding the resolved pagination.
     */
    public const string PAGINATION_ATTRIBUTE = '_ostrel_pagination';

    public function __construct(
        private PaginationSettings $settings,
    ) {
    }

    /**
     * @return iterable<Pagination|CursorPagination>
     */
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        $type = $argument->getType();
        if (Pagination::class !== $type && CursorPagination::class !== $type) {
            return [];
        }

        $list = $request->attributes->get(GetList::LIST_DEFAULT);
        $mode = \is_array($list) ? ($list['pagination'] ?? true) : false;
        if (Pagination::class === $type && true !== $mode) {
            throw new \LogicException(\sprintf('The argument "$%s" of type "%s" is only available on #[GetList] routes paginated by page number.', $argument->getName(), Pagination::class));
        }
        if (CursorPagination::class === $type && 'cursor' !== $mode) {
            throw new \LogicException(\sprintf('The argument "$%s" of type "%s" is only available on #[GetList] routes paginated by cursor: use "pagination: \'cursor\'".', $argument->getName(), CursorPagination::class));
        }

        $query = $request->query->all();
        $itemsPerPage = self::positiveInteger($query, $this->settings->itemsPerPageParameter)
            ?? (\is_int($list['itemsPerPage'] ?? null) ? $list['itemsPerPage'] : $this->settings->itemsPerPage);

        if (false !== $this->settings->maxItemsPerPage) {
            $itemsPerPage = min($itemsPerPage, $this->settings->maxItemsPerPage);
        }

        $pagination = CursorPagination::class === $type
            ? new CursorPagination(self::cursor($query, $this->settings->cursorParameter), $itemsPerPage)
            : self::page($query, $this->settings->pageParameter, $itemsPerPage);
        $request->attributes->set(self::PAGINATION_ATTRIBUTE, $pagination);

        return [$pagination];
    }

    /**
     * @param array<array-key, mixed> $query
     */
    private static function page(array $query, string $parameter, int $itemsPerPage): Pagination
    {
        $page = self::positiveInteger($query, $parameter) ?? 1;

        // The offset would not be an integer
        if ($page > intdiv(\PHP_INT_MAX, $itemsPerPage)) {
            throw new InvalidPaginationException(\sprintf('The query parameter "%s" is too large.', $parameter));
        }

        return new Pagination($page, $itemsPerPage);
    }

    /**
     * @param array<array-key, mixed> $query
     */
    private static function cursor(array $query, string $parameter): ?string
    {
        if (!\array_key_exists($parameter, $query)) {
            return null;
        }

        if (!\is_string($query[$parameter]) || '' === $query[$parameter]) {
            throw new InvalidPaginationException(\sprintf('The query parameter "%s" must be a non-empty string.', $parameter));
        }

        return $query[$parameter];
    }

    /**
     * @param array<array-key, mixed> $query
     */
    private static function positiveInteger(array $query, string $parameter): ?int
    {
        if (!\array_key_exists($parameter, $query)) {
            return null;
        }

        $value = \is_string($query[$parameter]) ? filter_var($query[$parameter], \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
        if (!\is_int($value)) {
            throw new InvalidPaginationException(\sprintf('The query parameter "%s" must be a positive integer.', $parameter));
        }

        return $value;
    }
}
