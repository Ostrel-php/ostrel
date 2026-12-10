# ADR 0011: Collections and pagination

- **Status:** Accepted
- **Date:** 2026-12-09

## Context

A route returning an array or an iterable is serialized by the view layer ([ADR 0009](0009-view-layer.md)) as a bare list: `[{...}, {...}]` in JSON, `<response><item key="0">...</item></response>` in XML. Nothing limits the number of items, and a bare JSON array cannot receive metadata later without breaking clients.

The OpenAPI generator needs a defined collection model, so it is settled first.

## Decision

### The `#[GetList]` attribute

Collection routes are declared with `#[GetList]`, an Ostrel HTTP method attribute fixing `GET`. It is explicit, as required by [ADR 0001](0001-positioning.md), carries the pagination settings of the route, and tells OpenAPI and the profiler that the route returns a collection. Like the other attributes, it works on controllers and on input DTOs ([ADR 0008](0008-dto-routes.md)), where the filter DTO declares the route:

```php
#[GetList('/books', handler: ListBooksHandler::class, itemsPerPage: 20)]
final readonly class BookFilter
{
    public ?string $author = null;
}

final readonly class ListBooksHandler
{
    public function __invoke(#[MapQueryString] BookFilter $filter, Pagination $pagination): Page
    {
        return $this->books->paginate($filter, $pagination);
    }
}
```

| Argument | Default | Meaning |
|---|---|---|
| `pagination` | `true` | Whether the route is paginated |
| `itemsPerPage` | global setting | Page size when the client does not ask for one |

The name `GetCollection` was rejected to avoid confusion with the operations of API Platform.

`#[Get]` returning an array keeps the behavior of ADR 0009: a bare list, without metadata.

### Pagination

- Page number pagination. Cursor pagination needs knowledge of the sort key and is left to a later extension, most likely with the Doctrine bridge.
- Query parameters: `page` (from 1) and `itemsPerPage`, renamable in the configuration. They are reserved: filter DTOs must not use them.
- Defaults: 30 items per page, at most 500, set under `ostrel.pagination` (`items_per_page`, `max_items_per_page`). The default page size can be overridden per route with the `itemsPerPage` argument; the maximum is an application-wide setting only. `max_items_per_page: false` removes the limit: only the developer can remove it, a client never can.
- A page size above the maximum is clamped to it. A page number or a page size that is not a positive integer, or a page number too large for its offset to be an integer, gives a `400` problem ([ADR 0010](0010-error-handling.md)). A page after the last one gives `200` with no items.
- The controller receives the pagination as an argument, `Pagination $pagination`, resolved from the query string according to the settings of the route. It exposes the page number, the page size, the offset and the limit. Asking for it on a route that is not a paginated `#[GetList]` is an error.

### The `Page` result

A paginated route returns a `Page`:

```php
return new Page($items, $pagination, totalItems: 95);  // full pagination
return new Page($items, $pagination);                  // partial pagination, no count
return Page::fromArray($allItems, $pagination);        // slices a small list in memory
```

- `Page` is a generic value object (`@template T`), so that `@return Page<BookView>` gives OpenAPI the type of the items.
- Without a total (partial pagination), the total members and the `last` link are omitted, and `next` is given when the page is full. This avoids a costly count query.
- A paginated route returning anything else than a `Page` fails with an explicit error rather than sending an unpaginated collection. With `pagination: false`, any iterable is accepted.
- The `map` option of `#[Serialize]` applies to the items of the page.
- The entity guard of ADR 0009 applies to every item.
- `stream` is not supported with `Page`.

### Representation

`#[GetList]` routes always answer with an envelope, paginated or not, so that enabling pagination later does not break clients:

```json
{
  "items": [{"title": "Dune"}],
  "pagination": {"page": 2, "itemsPerPage": 30, "totalItems": 95, "totalPages": 4},
  "links": {"self": "/books?page=2", "first": "/books?page=1", "prev": "/books?page=1", "next": "/books?page=3", "last": "/books?page=4"}
}
```

- Without pagination, only `items` is present.
- Links are relative references (path and query), which keep working behind a proxy. They keep the other query parameters, such as filters, and the effective page size.
- The `first`, `prev`, `next` and `last` links are also sent in a `Link` header ([RFC 8288][rfc8288]).
- In XML, the root element is `<collection>`, with an `<item>` element per item.

## Consequences

- Collections are bounded by default, and their representation can evolve without breaking clients.
- Controllers keep building their results explicitly: Ostrel never runs queries.
- Large tables can avoid count queries with partial pagination.
- The pagination value objects are the integration point of the future Doctrine bridge and of the filtering and sorting step.

[rfc8288]: https://www.rfc-editor.org/rfc/rfc8288
