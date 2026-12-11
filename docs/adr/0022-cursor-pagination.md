# ADR 0022: Cursor pagination

- **Status:** Accepted
- **Date:** 2026-12-11

## Context

Collections are paginated by page number ([ADR 0011](0011-collections-and-pagination.md)). On large tables, a deep page costs as much as all the rows before it, and a list that changes while it is read repeats or skips items between pages. Cursor pagination solves both: a page starts after the last item of the previous one. ADR 0011 left it to a later extension, and the Doctrine bridge ([ADR 0019](0019-doctrine-bridge.md)) did not support it at first.

Read in the sources of Doctrine ORM 3.8.0:

- `CursorPaginator`, available since 3.7.0, the minimum version, takes the page size in its constructor and a position in `paginate()`: a `Cursor` or its encoded string, `null` for the first page. It returns a `CursorPage` with `hasNextPage()`, `hasPreviousPage()`, `getNextCursorAsString()` and `getPreviousCursorAsString()`. It reads one more row than the page size instead of counting.
- The encoded cursor is a URL-safe Base64 JSON object holding the values of the sorted columns of the last item. They are bound as parameters: a tampered cursor only moves the position inside the results allowed by the query.
- The cursor does not record the sort. Used with another sort, its values are compared with `NULL`: the page is wrong, without error.
- The condition `column > :value` excludes the rows where the column is `NULL`: sorting on a nullable column skips them.

## Decision

### Route

A route chooses its pagination with `#[GetList]`:

```php
#[GetList('/books', pagination: 'cursor', sortable: ['title', 'publishedAt'], defaultSort: '-publishedAt')]
public function list(CursorPagination $pagination, Sort $sort): CursorPage
```

| `pagination` | Mode |
|---|---|
| `true` (default) | Page numbers ([ADR 0011](0011-collections-and-pagination.md)) |
| `'cursor'` | Cursors |
| `false` | None |

A route uses one mode only. Any other string is refused when the attribute is built.

### Values

- `Ostrel\Pagination\CursorPagination` is the argument of cursor routes: `cursor`, the opaque position given by the client or `null` for the first page, and `itemsPerPage`. Asking for it on another route is an error, like `Pagination`.
- `Ostrel\Pagination\CursorPage<T>` is their result: `items`, `pagination`, and the `next` and `previous` cursors, `null` when there is no such page. `withItems()` replaces the items, as on `Page`.

They are distinct from `Pagination` and `Page`, whose shape is covered by the compatibility promise ([ADR 0021](0021-public-api-and-compatibility.md)). The core treats a cursor as an opaque string: an application without Doctrine can build its own.

### Query parameters

- `cursor`, renamable with `ostrel.pagination.cursor_parameter`. It is reserved on cursor routes, like `page` on the others: a filter DTO of a route paginated by page number may still have a `cursor` property.
- `itemsPerPage`, with the same default, maximum and errors as page numbers.
- A cursor that is not a string gives a `400` problem.

### Representation

The envelope of ADR 0011, without total and `last` link:

```json
{
  "items": [{"title": "Dune"}],
  "pagination": {"itemsPerPage": 30},
  "links": {"self": "/books?cursor=eyJz...", "first": "/books", "prev": "/books?cursor=eyJw...", "next": "/books?cursor=eyJu..."}
}
```

`first`, `prev` and `next` are also sent in the `Link` header. The links keep the other query parameters and the effective page size.

### Doctrine bridge

`QueryPaginator::paginateByCursor()` mirrors `paginate()`:

```php
public function paginateByCursor(QueryBuilder $query, CursorPagination $pagination, ?Sort $sort = null, ?string $map = null, array $sortFields = []): CursorPage
```

- The query is sorted as with `paginate()`, ending with the identifier, and paginated with `CursorPaginator`. Its rules apply: a single root entity, selected, with a single identifier.
- The cursor given to the client wraps the cursor of Doctrine and the sort it was built for, in URL-safe Base64 JSON. A cursor that cannot be decoded, or that was built for another sort, gives a `400` problem instead of a wrong page. It is not signed: like the cursor of Doctrine, a tampered value only moves the position.

### Nullable columns

Sorting on a nullable column is allowed, but rows where it is `NULL` are skipped. The documentation warns about it in a prominent warning. The maker does not offer nullable fields as sortable on cursor routes.

### OpenAPI and profiler

- OpenAPI describes the `cursor` and `itemsPerPage` parameters and the envelope without total and `last` link.
- The profiler panel shows the mode, the cursor received, the page size and whether a next or previous page exists.

### Maker

`ostrel:make:crud --pagination=cursor` generates a cursor list based on `paginateByCursor()`. The default, `page`, keeps page numbers.

## Consequences

- Large or changing lists get stable pages, without count query.
- Clients cannot jump to a page or know the total: the choice belongs to the route.
- Rows with `NULL` in a sorted column are skipped silently: the developer chooses the sortable fields.
- `CursorPagination`, `CursorPage`, the `pagination: 'cursor'` value and `paginateByCursor()` join the public API.
- Doctrine ORM 3.7.6 becomes the minimum version: earlier 3.7 versions fail to paginate by cursor on a joined field.
