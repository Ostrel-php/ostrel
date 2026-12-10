# ADR 0019: Doctrine bridge

- **Status:** Accepted
- **Date:** 2026-12-10

## Context

Ostrel gives validated values to collection routes: `Pagination` ([ADR 0011](0011-collections-and-pagination.md)), `Sort` and a filter DTO ([ADR 0013](0013-filtering-and-sorting.md)). Turning them into a Doctrine query is left to the application, with the same code in every list.

Measured on Doctrine ORM 3.8:

- `OffsetPaginator`, added in 3.7, is stateless and counts on demand. It replaces `Paginator`, deprecated.
- `QueryBuilder::addOrderBy()` takes a `\SortDirection`, the type used by `Sort`.
- `CursorPaginator` compares the sorted columns with the values of the last item: rows are skipped when one of them is `NULL`.

Symfony already loads the entity typed on a controller argument from the path.

## Decision

### Packaging

The bridge is part of `ostrel-php/ostrel`, in `src/Bridge/Doctrine/`. Like the maker, it is an optional integration: its services only exist when the application registers DoctrineBundle, and its versions are constrained by `conflict`. A separate package would need its own repository and synchronized versions for a few classes.

### Collections

Two services, called by the controller or the handler. Nothing is applied implicitly:

```php
#[GetList('', sortable: ['title', 'author'], defaultSort: 'title')]
public function list(Pagination $pagination, Sort $sort, #[MapFilter] BookFilter $filter = new BookFilter()): Page
{
    $query = $this->books->createQueryBuilder('b')->join('b.author', 'a');
    $this->queryFilter->apply($query, $filter);

    return $this->queryPaginator->paginate($query, $pagination, $sort, BookView::class, sortFields: ['author' => 'a.name']);
}
```

`QueryPaginator::paginate()` returns a `Page`:

- The query is ordered by the fields of `Sort`, on the root entity unless `sortFields` says otherwise, then by the identifier: pages do not overlap when sorted values are equal. An order already set on the query comes first.
- The `QueryBuilder` given is left unchanged.
- The items are mapped to the given class with ObjectMapper. Without a class, the page holds the entities, to be mapped with `Page::withItems()`.
- `count: false` gives a partial pagination, without a count query.
- The collection mode of Doctrine, which needs one more query, is only used when the query has a join.

### Filters

`QueryFilter::apply()` adds a condition for each property of the filter:

| Value | Condition |
|---|---|
| `null`, empty list, empty text with `Contains` or `StartsWith` | none |
| list | `IN` |
| other | equality |

`#[FilterBy]` changes the operator or the field:

```php
final readonly class BookFilter
{
    public function __construct(
        #[FilterBy(FilterOperator::Contains)]
        public ?string $title = null,
        #[FilterBy(field: 'a.name')]
        public ?string $author = null,
        public ?PriceRange $price = null,
        #[FilterBy(apply: false)]
        public ?string $search = null,
    ) {}
}

final readonly class PriceRange
{
    public function __construct(
        #[FilterBy(FilterOperator::GreaterThanOrEqual)]
        public ?int $gte = null,
        #[FilterBy(FilterOperator::LessThanOrEqual)]
        public ?int $lte = null,
    ) {}
}
```

- The operators are equality, the four comparisons, `Contains` and `StartsWith`. The last two ignore case on every database, and the wildcards sent by the client are escaped.
- The properties of a nested object apply to the field of the property holding it: `price[gte]` filters on `price`.
- `apply: false` leaves a property to the application.
- A property named after an association is compared with the identifier of the associated entity. A field of a join uses its alias: `a.name`.
- A value that the column cannot hold never matches, such as an integer out of range or a null character. PostgreSQL refuses to compare them: without this rule, a client could cause a `500`.
- JSON columns cannot be compared: they are refused, and left to the application.
- A property that is not a field of the entity is a developer error. Every property is checked on every call, even without a value, so that the mistake shows at the first request.

The filter DTO only describes a query: `#[FilterBy]` has no effect without a call to `apply()`.

### Single entities

`#[Get]`, `#[Put]`, `#[Patch]` and `#[Delete]` routes keep the Symfony mechanism, on controllers and on handlers:

```php
#[Patch('/{id:book<\d+>}')]
public function update(Book $book, #[MapRequestPayload] UpdateBook $input): BookView
```

- The signature says what is loaded: `Book $book` is one query, run before the method, on the field named by the path: `{id:book}`, `{slug:book}`. An unknown identifier gives a `404` problem, before the payload is validated.
- `#[MapEntity]` covers the other cases, such as several fields, or a repository method with joins to avoid one query per association.
- An application that prefers to run the query itself types the argument `int $id`.
- Nothing is saved implicitly: the method calls `flush()`.

The bridge does not load entities. It fixes what the mechanism lacks in an API:

- A value that PostgreSQL refuses to compare with the column, such as an integer out of range or a malformed UUID, gives a `404` problem instead of a `500`. The Symfony resolver is decorated for Ostrel routes: only the database errors caused by the value are translated.
- The OpenAPI document gives the type of the path variables, read from the properties of the entity, and the `404` response.

### Entity guard

The guard of [ADR 0009](0009-view-layer.md) only knows entities mapped with attributes. With the bridge, it relies on the Doctrine metadata and covers every mapping.

### Maker

`ostrel:make:crud` ([ADR 0017](0017-maker.md)) uses the bridge in the generated list.

### Cursor pagination

Not supported at first: rows with `NULL` in a sorted column would be skipped, and the representation of collections would change.

## Consequences

- A filtered, sorted and paginated list takes a few lines, still readable and started by the developer.
- Queries that do not fit the bridge keep using Doctrine directly: the bridge works on an ordinary `QueryBuilder`.
- Doctrine ORM 3.7 is the minimum version.
- Queries with several root entities, or whose root entity has a composite identifier, are refused by the bridge.
