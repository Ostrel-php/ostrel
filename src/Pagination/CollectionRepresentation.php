<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Pagination;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\ObjectMapper\ObjectMapperInterface;

/**
 * Builds the envelope of #[GetList] responses (ADR 0011).
 *
 * @internal
 */
final readonly class CollectionRepresentation
{
    private const array LINK_RELATIONS = ['first', 'prev', 'next', 'last'];

    public function __construct(
        private PaginationSettings $settings,
        private ObjectMapperInterface $objectMapper,
    ) {
    }

    /**
     * @param mixed             $pagination Pagination mode of the route: true, false or "cursor"
     * @param class-string|null $map        Output class each item is mapped to
     *
     * @return array{array<string, mixed>, array<string, string>} The data to serialize and the headers to add
     */
    public function build(mixed $result, mixed $pagination, ?string $map, Request $request): array
    {
        $route = $request->attributes->get('_route');
        $route = \is_string($route) ? $route : $request->getPathInfo();

        if (true === $pagination && !$result instanceof Page) {
            throw new \LogicException(\sprintf('The controller of the paginated #[GetList] route "%s" must return a "%s", "%s" given. Use "pagination: false" to return any iterable.', $route, Page::class, get_debug_type($result)));
        }
        if ('cursor' === $pagination && !$result instanceof CursorPage) {
            throw new \LogicException(\sprintf('The controller of the #[GetList] route "%s", paginated by cursor, must return a "%s", "%s" given.', $route, CursorPage::class, get_debug_type($result)));
        }

        $items = match (true) {
            $result instanceof Page, $result instanceof CursorPage => $result->items,
            \is_array($result) => array_values($result),
            $result instanceof \Traversable => iterator_to_array($result, false),
            default => throw new \LogicException(\sprintf('The controller of the #[GetList] route "%s" must return an iterable, "%s" given.', $route, get_debug_type($result))),
        };

        if (null !== $map) {
            $items = $this->map($items, $map);
        }

        $data = ['items' => 'xml' === $request->getRequestFormat() ? ['item' => $items] : $items];
        if (true === $pagination) {
            $data['pagination'] = ['page' => $result->pagination->page, 'itemsPerPage' => $result->pagination->itemsPerPage];
            if (null !== $result->totalItems) {
                $data['pagination'] += ['totalItems' => $result->totalItems, 'totalPages' => $result->totalPages()];
            }
            $links = $this->pageLinks($result, $request);
        } elseif ('cursor' === $pagination) {
            $data['pagination'] = ['itemsPerPage' => $result->pagination->itemsPerPage];
            $links = $this->cursorLinks($result, $request);
        } else {
            return [$data, []];
        }

        $data['links'] = $links;

        $linkHeader = [];
        foreach (self::LINK_RELATIONS as $relation) {
            if (isset($links[$relation])) {
                $linkHeader[] = \sprintf('<%s>; rel="%s"', $links[$relation], $relation);
            }
        }

        return [$data, ['Link' => implode(', ', $linkHeader)]];
    }

    /**
     * @param list<mixed>  $items
     * @param class-string $class
     *
     * @return list<mixed>
     */
    private function map(array $items, string $class): array
    {
        return array_map(fn (mixed $item): mixed => \is_object($item) ? $this->objectMapper->map($item, $class) : $item, $items);
    }

    /**
     * Relative references keeping the other query parameters.
     *
     * @param Page<mixed> $page
     *
     * @return array<string, string>
     */
    private function pageLinks(Page $page, Request $request): array
    {
        $link = $this->link($request, $page->pagination->itemsPerPage, $this->settings->pageParameter);

        $current = $page->pagination->page;
        $links = ['self' => $link($current), 'first' => $link(1)];
        if ($page->hasPrevious()) {
            $links['prev'] = $link($current - 1);
        }
        if ($page->hasNext()) {
            $links['next'] = $link($current + 1);
        }
        if (null !== $totalPages = $page->totalPages()) {
            $links['last'] = $link($totalPages);
        }

        return $links;
    }

    /**
     * Relative references keeping the other query parameters, without total: no "last" link.
     *
     * @param CursorPage<mixed> $page
     *
     * @return array<string, string>
     */
    private function cursorLinks(CursorPage $page, Request $request): array
    {
        $link = $this->link($request, $page->pagination->itemsPerPage, $this->settings->cursorParameter);

        $links = ['self' => $link($page->pagination->cursor), 'first' => $link(null)];
        if (null !== $page->previous) {
            $links['prev'] = $link($page->previous);
        }
        if (null !== $page->next) {
            $links['next'] = $link($page->next);
        }

        return $links;
    }

    /**
     * Builds the links of a collection, keeping the other query parameters and the effective page size.
     *
     * @return \Closure(int|string|null): string Link to the given position, the parameter is removed when null
     */
    private function link(Request $request, int $itemsPerPage, string $parameter): \Closure
    {
        $query = $request->query->all();
        // The effective page size, when the client asked for one
        if (\array_key_exists($this->settings->itemsPerPageParameter, $query)) {
            $query[$this->settings->itemsPerPageParameter] = $itemsPerPage;
        }

        $path = $request->getBaseUrl().$request->getPathInfo();

        return static function (int|string|null $position) use ($path, $query, $parameter): string {
            $parameters = [...$query, $parameter => $position];
            if (null === $position) {
                unset($parameters[$parameter]);
            }

            return [] === $parameters ? $path : $path.'?'.http_build_query($parameters, '', '&', \PHP_QUERY_RFC3986);
        };
    }
}
