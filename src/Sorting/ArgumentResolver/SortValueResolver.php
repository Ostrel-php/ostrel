<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Sorting\ArgumentResolver;

use Ostrel\Attribute\GetList;
use Ostrel\Sorting\Exception\InvalidSortException;
use Ostrel\Sorting\Sort;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

/**
 * Resolves the Sort argument of #[GetList] routes with sortable fields (ADR 0013).
 *
 * @internal
 */
final readonly class SortValueResolver implements ValueResolverInterface
{
    public function __construct(
        private string $parameter = 'sort',
    ) {
    }

    /**
     * @return iterable<Sort>
     */
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        if (Sort::class !== $argument->getType()) {
            return [];
        }

        $list = $request->attributes->get(GetList::LIST_DEFAULT);
        /** @var list<string> $sortable */
        $sortable = \is_array($list) && \is_array($list['sortable'] ?? null) ? $list['sortable'] : [];
        if ([] === $sortable) {
            throw new \LogicException(\sprintf('The argument "$%s" of type "%s" is only available on #[GetList] routes declaring sortable fields.', $argument->getName(), Sort::class));
        }

        $value = $request->query->all()[$this->parameter] ?? null;
        if (null === $value || '' === $value) {
            $default = \is_array($list) && \is_string($list['defaultSort'] ?? null) ? $list['defaultSort'] : null;

            return [null === $default ? new Sort() : Sort::fromString($default, $sortable)];
        }

        if (!\is_string($value)) {
            throw self::invalid(\sprintf('The query parameter "%s" must be a string.', $this->parameter), $sortable);
        }

        try {
            return [Sort::fromString($value, $sortable)];
        } catch (\InvalidArgumentException $exception) {
            throw self::invalid($exception->getMessage(), $sortable, $exception);
        }
    }

    /**
     * @param list<string> $sortable
     */
    private static function invalid(string $reason, array $sortable, ?\Throwable $previous = null): InvalidSortException
    {
        return new InvalidSortException(\sprintf('%s Sortable fields: "%s".', $reason, implode('", "', $sortable)), $previous);
    }
}
