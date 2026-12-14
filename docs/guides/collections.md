---
title: Collections
description: "Paginate, sort and filter lists with #[GetList]."
---

A route returning a list is declared with `#[GetList]`. It is paginated by default, and can be sorted and filtered by the client.

```php
use Ostrel\Attribute\GetList;
use Ostrel\Attribute\MapFilter;
use Ostrel\Pagination\Page;
use Ostrel\Pagination\Pagination;
use Ostrel\Sorting\Sort;

/**
 * @return Page<BookView>
 */
#[GetList('/books', sortable: ['title', 'year'], defaultSort: '-year')]
public function list(Pagination $pagination, Sort $sort, #[MapFilter] BookFilter $filter = new BookFilter()): Page
{
    $books = $this->books->search($filter, $sort, $pagination->offset(), $pagination->limit());

    return new Page(array_map(BookView::from(...), $books), $pagination, totalItems: $this->books->count($filter));
}
```

The controller receives validated values, and builds its query itself. With Doctrine, the [Doctrine bridge](../doctrine/lists.md) applies them to a query builder of your repository.

## The response

`GET /books?page=2&itemsPerPage=2` answers:

```json
{
    "items": [
        {"id": 3, "title": "Foundation", "author": "Isaac Asimov"},
        {"id": 2, "title": "Hyperion", "author": "Dan Simmons"}
    ],
    "pagination": {"page": 2, "itemsPerPage": 2, "totalItems": 5, "totalPages": 3},
    "links": {
        "self": "/books?page=2&itemsPerPage=2",
        "first": "/books?page=1&itemsPerPage=2",
        "prev": "/books?page=1&itemsPerPage=2",
        "next": "/books?page=3&itemsPerPage=2",
        "last": "/books?page=3&itemsPerPage=2"
    }
}
```

- The links are relative to the host, so they keep working behind a proxy. They keep the other query parameters, such as filters and the sort order.
- `first`, `prev`, `next` and `last` are also sent in a `Link` header ([RFC 8288][rfc8288]).
- In XML, the root element is `<collection>`, with an `<item>` element per item.
- A `#[GetList]` route always answers with this envelope, even without pagination: only `items` is then present. Enabling pagination later does not break clients.

## Pagination

The client chooses the page with two query parameters:

| Parameter | Meaning | Default |
|---|---|---|
| `page` | Page number, from 1 | `1` |
| `itemsPerPage` | Page size | `30`, or the `itemsPerPage` of the route |

- A page size above the maximum, `500` by default, is lowered to it.
- A page number or a page size that is not a positive integer gives a `400` problem.
- A page after the last one gives `200` with no items.

The `Pagination` argument holds the page asked by the client: `page`, `itemsPerPage`, and the `offset()` and `limit()` of the query. It can only be asked for on a paginated `#[GetList]` route.

### The `Page` result

A paginated route returns a `Page`, the items of the page with the pagination:

```php
return new Page($items, $pagination, totalItems: 95); // With a total
return new Page($items, $pagination);                 // Without a total
return Page::fromArray($allItems, $pagination);       // Slices a list held in memory
```

Counting the items of a large table can be costly. Without a total, the response has no `totalItems`, `totalPages` nor `last` link, and gives a `next` link when the page is full.

`$page->withItems($views)` returns the same page with other items, such as output DTOs built from entities. The `map` option of `#[Serialize]` also applies to each item:

```php
#[GetList('/books')]
#[Serialize(map: BookView::class)]
public function list(Pagination $pagination): Page
{
    return new Page($this->books->findPage($pagination), $pagination);
}
```

The `@return Page<BookView>` PHPDoc gives the type of the items to [OpenAPI](openapi.md).

A paginated route returning anything else than a `Page` fails, rather than sending a collection without limit.

### Settings

| Argument of `#[GetList]` | Meaning | Default |
|---|---|---|
| `pagination` | `true` for page numbers, `'cursor'` for [cursors](#cursor-pagination), `false` for none | `true` |
| `itemsPerPage` | Page size of the route | `ostrel.pagination.items_per_page` |

With `pagination: false`, the controller returns an array or any iterable.

The default page size, the maximum and the names of the parameters are set under `ostrel.pagination`. `max_items_per_page: false` removes the maximum: only you can remove it, a client never can. See [Configuration](../configuration.md).

## Cursor pagination

With page numbers, a deep page costs as much as all the rows before it, and a list that changes while it is read repeats or skips items. A cursor solves both: the page starts after the last item of the previous one.

```php
use Ostrel\Pagination\CursorPage;
use Ostrel\Pagination\CursorPagination;

/**
 * @return CursorPage<BookView>
 */
#[GetList('/books', pagination: 'cursor', sortable: ['title'], defaultSort: 'title')]
public function list(CursorPagination $pagination, Sort $sort): CursorPage
{
    return $this->books->after($pagination->cursor, $pagination->itemsPerPage, $sort);
}
```

`GET /books?itemsPerPage=2` answers:

```json
{
    "items": [{"title": "Dune"}, {"title": "Dune Messiah"}],
    "pagination": {"itemsPerPage": 2},
    "links": {
        "self": "/books?itemsPerPage=2",
        "first": "/books?itemsPerPage=2",
        "next": "/books?itemsPerPage=2&cursor=eyJvcmRlciI6..."
    }
}
```

- The client follows the links: a cursor is an opaque string, given by the previous response. Without `cursor`, the first page is returned.
- `itemsPerPage` works as with page numbers. A `cursor` that is empty or not a string gives a `400` problem.
- There is no total and no `last` link: a client cannot jump to a page.
- `first`, `prev` and `next` are also sent in the `Link` header.

The `CursorPagination` argument holds `cursor`, `null` for the first page, and `itemsPerPage`. The route returns a `CursorPage`: the items, the pagination and the cursors of the next and previous pages, `null` when there is none.

```php
return new CursorPage($items, $pagination, next: $nextCursor, previous: $previousCursor);
```

How a cursor is built is up to you. With Doctrine, `QueryPaginator::paginateByCursor()` builds them: see [Lists with the bridge](../doctrine/lists.md#cursor-pagination). `withItems()` and the `map` option of `#[Serialize]` work as with `Page`.

The name of the parameter is set with `ostrel.pagination.cursor_parameter`.

## Sorting

The client chooses the order with the `sort` parameter, a comma-separated list of fields. A leading `-` means descending:

```
GET /books?sort=-year,title
```

The route declares the fields the client may sort on, and an optional default order:

```php
#[GetList('/books', sortable: ['title', 'year'], defaultSort: '-year')]
```

The `Sort` argument holds the order: the default one when the client gives none, or no field. It is a list of `SortField`, each with a `field` and a [`\SortDirection`][sort-direction]:

```php
foreach ($sort as $field) {
    $query->addOrderBy('b.'.$field->field, \SortDirection::Descending === $field->direction ? 'DESC' : 'ASC');
}

$sort->direction('year'); // \SortDirection::Descending, or null when not sorted on
```

An unknown field, a field given twice or a malformed value gives a `400` problem listing the sortable fields:

```json
{
    "type": "about:blank",
    "title": "Bad Request",
    "status": 400,
    "detail": "The field \"price\" is not sortable. Sortable fields: \"title\", \"year\".",
    "instance": "urn:uuid:e7db0771-dcdf-419c-ac74-fff09cf32cfc"
}
```

- `Sort` can only be asked for on a route with `sortable` fields.
- Sorting also works without pagination.

:::caution
The field names come from the client: map each one to a column you choose, as above, rather than inserting it in a query as is. Only the `sortable` fields can reach the controller.
:::

## Filters

A filter is a DTO mapped from the query string by `#[MapFilter]`. Ostrel defines no filter language: the properties of the DTO are the filters.

```php
use Symfony\Component\Validator\Constraints as Assert;

final readonly class BookFilter
{
    public function __construct(
        public ?string $author = null,
        #[Assert\Range(min: 1900, max: 2100)]
        public ?int $publishedAfter = null,
    ) {
    }
}
```

```
GET /books?author=Frank%20Herbert&publishedAfter=1960
```

- `#[MapFilter]` is the Symfony `#[MapQueryString]`, with a `400` status for invalid values instead of `404`. It takes the same arguments.
- Symfony maps lists (`tags[]=a&tags[]=b`) and nested objects (`price[gte]=10`), with `#[Assert\Valid]` on the nested DTO.
- Unknown parameters are ignored.
- The default value, `= new BookFilter()`, gives the controller a filter even when the query string is empty.

The pagination and sort parameters are reserved: a filter cannot have a `page`, `itemsPerPage` or `sort` property, `cursor` on a cursor route, or the names you configured. This is checked when the container is compiled, for the controllers registered as services and for the handlers, with the names given by `#[SerializedName]`. A name converter of the serializer, such as snake case, is not taken into account.

## On a DTO

On a [route declared on a DTO](dto-routes.md), the filter DTO carries the `#[GetList]` route:

```php
#[GetList('/books', handler: ListBooksHandler::class, sortable: ['title'])]
final readonly class BookFilter
{
    public function __construct(
        public ?string $author = null,
    ) {
    }
}

final readonly class ListBooksHandler
{
    /**
     * @return Page<BookView>
     */
    public function __invoke(#[MapFilter] BookFilter $filter, Pagination $pagination, Sort $sort): Page
    {
        // ...
    }
}
```

The design is described in [ADR 0011](../adr/0011-collections-and-pagination.md), [ADR 0013](../adr/0013-filtering-and-sorting.md) and [ADR 0022](../adr/0022-cursor-pagination.md).

[rfc8288]: https://www.rfc-editor.org/rfc/rfc8288
[sort-direction]: https://www.php.net/releases/8.6/en.php
