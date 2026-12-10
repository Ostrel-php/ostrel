# ADR 0013: Filtering and sorting

- **Status:** Accepted
- **Date:** 2026-12-09

## Context

Collection routes ([ADR 0011](0011-collections-and-pagination.md)) need filters and a sort order chosen by the client.

Symfony already maps a query string to a filter DTO with [`#[MapQueryString]`][symfony-mapping]. Measured on Symfony 8.2, it handles scalars, lists (`tags[]=a&tags[]=b`), nested objects (`price[gte]=10`), booleans and dates, ignores unknown parameters, and rejects invalid values with a problem ([ADR 0010](0010-error-handling.md)) whose status is the `validationFailedStatusCode` of the attribute, `404` by default. Nothing comparable exists for sorting.

## Decision

### Filters

Ostrel defines no filter language. A filter is a DTO mapped by `#[MapFilter]`, written once on the controller or handler parameter, with validation constraints when needed:

```php
final readonly class BookFilter
{
    /**
     * @param list<string> $tags
     */
    public function __construct(
        public ?string $author = null,
        public array $tags = [],
        #[Assert\Valid]
        public ?PriceRange $price = null,
        public ?bool $available = null,
    ) {}
}

#[GetList('/books', sortable: ['title', 'publishedAt'], defaultSort: '-publishedAt')]
public function list(Pagination $pagination, Sort $sort, #[MapFilter] BookFilter $filter = new BookFilter()): Page
```

- `#[MapFilter]` extends `#[MapQueryString]` and takes the same arguments; only `validationFailedStatusCode` defaults to `400` instead of `404`. An invalid filter value is a client error on an existing collection, reported like the pagination and sorting errors. A plain `#[MapQueryString]` keeps working, with its own status.
- Operators are plain properties named by the developer (`price[gte]`), not an Ostrel syntax.
- A default value (`= new BookFilter()`) gives the controller a filter object even when the query string is empty.

### Reserved parameters

The pagination parameters (`page`, `itemsPerPage`) and the sort parameter (`sort`), with their configured names, must not be properties of a filter DTO: their value would have two meanings.

A compiler pass checks it when the container is compiled, so that the error shows at `cache:clear`, at deployment or when tests boot, never during a request:

- for every `#[GetList]` method of a controller registered as a service, and for every handler of a `#[GetList]` route declared on a DTO, the DTO of the parameter carrying `#[MapFilter]` or `#[MapQueryString]` is inspected, unless it is mapped under a `key`;
- a DTO declaring a `#[GetList]` route is inspected too.

Controllers that are not registered as services are not checked; this is documented.

### Sorting

The sort order follows the [JSON:API convention][jsonapi-sorting]:

```
GET /books?sort=-publishedAt,title
```

- A comma-separated list of fields; a leading `-` means descending, otherwise ascending.
- The parameter is named `sort`, renamable under `ostrel.sorting.parameter`.
- The sortable fields are declared on the route, with an optional default order:

  ```php
  #[GetList('/books', sortable: ['title', 'publishedAt'], defaultSort: '-publishedAt')]
  ```

  A default order using a field that is not sortable is rejected when the attribute is created.
- The controller receives a `Sort` argument: an ordered list of fields, each with a [`\SortDirection`][php-sort-direction] (native on PHP 8.6, polyfilled before, see [ADR 0003](0003-php-version-strategy.md)). Without the parameter, or with an empty one, it holds the default order, or no field.
- Asking for `Sort` on a route without `sortable` fields is a developer error.
- An unknown field, a field given twice, a malformed value, or a `sort` parameter sent to a route without `sortable` fields gives a `400` problem whose detail lists the sortable fields.
- Sorting does not depend on pagination: it also works with `#[GetList(pagination: false)]`.
- The pagination links keep the sort parameter, like every other query parameter.

### Applying filters and sorts

Ostrel only provides validated values. Translating them into a query (`publishedAt` to `b.publishedAt`, a filter to a `WHERE` clause) is done by the controller, and later by the Doctrine bridge ([roadmap](../roadmap.md), Phase 4).

## Consequences

- Filters reuse the Symfony mapping and validation; Ostrel adds no syntax to learn, only an attribute with a better default status.
- The filter DTO of a route is marked explicitly, so the OpenAPI generator can describe it.
- The sortable fields are explicit, so the OpenAPI generator can list them.
- Conflicts between filters and reserved parameters are caught before production.
- Ostrel never builds queries: the controller stays the entry point of the data access.

[symfony-mapping]: https://symfony.com/doc/current/controller.html#automatic-mapping-of-the-request
[jsonapi-sorting]: https://jsonapi.org/format/#fetching-sorting
[php-sort-direction]: https://www.php.net/releases/8.6/en.php
