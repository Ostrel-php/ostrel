---
title: Lists with the bridge
description: Filter, sort and paginate a Doctrine query in a few lines.
---

A [collection route](../guides/collections.md) receives a `Pagination`, a `Sort` and a filter DTO. The Doctrine bridge applies them to a `QueryBuilder` with two services, `QueryFilter` and `QueryPaginator`, that the controller calls itself:

```php
use App\Dto\Book\BookView;
use App\Filter\BookFilter;
use App\Repository\BookRepository;
use Ostrel\Attribute\GetList;
use Ostrel\Attribute\MapFilter;
use Ostrel\Bridge\Doctrine\QueryFilter;
use Ostrel\Bridge\Doctrine\QueryPaginator;
use Ostrel\Pagination\Page;
use Ostrel\Pagination\Pagination;
use Ostrel\Sorting\Sort;

final readonly class BookController
{
    public function __construct(
        private BookRepository $books,
        private QueryFilter $queryFilter,
        private QueryPaginator $queryPaginator,
    ) {
    }

    /**
     * @return Page<BookView>
     */
    #[GetList('/books', sortable: ['title', 'year', 'author'], defaultSort: 'title')]
    public function list(Pagination $pagination, Sort $sort, #[MapFilter] BookFilter $filter = new BookFilter()): Page
    {
        $query = $this->books->createQueryBuilder('b')->join('b.author', 'a');
        $this->queryFilter->apply($query, $filter);

        return $this->queryPaginator->paginate($query, $pagination, $sort, BookView::class, sortFields: ['author' => 'a.name']);
    }
}
```

`GET /books?author=Ursula%20K.%20Le%20Guin&year[gte]=1970&sort=-year` then answers:

```json
{
    "items": [{"id": 5, "title": "The Dispossessed", "year": 1974}],
    "pagination": {"page": 1, "itemsPerPage": 30, "totalItems": 1, "totalPages": 1},
    "links": {
        "self": "/books?author=Ursula%20K.%20Le%20Guin&year%5Bgte%5D=1970&sort=-year&page=1",
        "first": "/books?author=Ursula%20K.%20Le%20Guin&year%5Bgte%5D=1970&sort=-year&page=1",
        "last": "/books?author=Ursula%20K.%20Le%20Guin&year%5Bgte%5D=1970&sort=-year&page=1"
    }
}
```

Nothing is applied implicitly: the query stays yours, with its own joins and conditions. A query that does not fit the bridge keeps using Doctrine directly.

## Filters

`QueryFilter::apply()` adds a condition to the query for each property of the filter DTO:

| Value of the property | Condition |
|---|---|
| `null`, or an empty list | None |
| A list | `IN` |
| Anything else | Equality |

`#[FilterBy]` changes the operator, or the field compared:

```php
namespace App\Filter;

use Ostrel\Bridge\Doctrine\FilterBy;
use Ostrel\Bridge\Doctrine\FilterOperator;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class BookFilter
{
    public function __construct(
        #[FilterBy(FilterOperator::Contains)]
        public ?string $title = null,
        #[FilterBy(field: 'a.name')]
        public ?string $author = null,
        #[Assert\Valid]
        public ?YearRange $year = null,
        #[FilterBy(apply: false)]
        public ?bool $recent = null,
    ) {
    }
}

final readonly class YearRange
{
    public function __construct(
        #[FilterBy(FilterOperator::GreaterThanOrEqual)]
        public ?int $gte = null,
        #[FilterBy(FilterOperator::LessThanOrEqual)]
        public ?int $lte = null,
    ) {
    }
}
```

| Request | Condition |
|---|---|
| `?title=dune` | The title contains `dune`, whatever the case |
| `?author=Dan%20Simmons` | `a.name = 'Dan Simmons'` |
| `?year[gte]=1970&year[lte]=1979` | `b.year >= 1970 AND b.year <= 1979` |
| `?recent=1` | None: left to the controller |

### Operators

| `FilterOperator` | Condition |
|---|---|
| `Equal` | `=`, or `IN` for a list. The default |
| `GreaterThan`, `GreaterThanOrEqual`, `LessThan`, `LessThanOrEqual` | `>`, `>=`, `<`, `<=` |
| `Contains` | The field contains the text, whatever the case |
| `StartsWith` | The field starts with the text, whatever the case |

`Contains` and `StartsWith` ignore case on every database, and escape the `%` and `_` wildcards sent by the client: `?title=%25` looks for a title containing `%`. An empty text adds no condition.

### Fields

- A property is compared with the field of the same name on the root entity of the query. `field` names another one, or a field of a join with its alias: `a.name`.
- The properties of a nested object apply to the field of the property holding it: `year[gte]` filters on `year`.
- A property named after an association, such as `author`, is compared with the identifier of the associated entity: `?author=3`.
- `apply: false` leaves a property to the controller, as `recent` above:

  ```php
  $this->queryFilter->apply($query, $filter);
  if ($filter->recent) {
      $query->andWhere('b.year >= 1970');
  }
  ```

A value that the column cannot hold, such as a number out of range, never matches, instead of causing a database error. JSON columns cannot be compared, and are refused.

A property that is not a field of the entity is a mistake of the developer, reported at the first request: every property is checked on every call, even without a value.

The filter DTO only describes the query: `#[FilterBy]` has no effect without a call to `apply()`.

## Sorting and pagination

`QueryPaginator::paginate()` runs the query and returns a `Page`:

```php
public function paginate(
    QueryBuilder $query,
    Pagination $pagination,
    ?Sort $sort = null,
    ?string $map = null,
    array $sortFields = [],
    bool $count = true,
): Page
```

- The query is ordered by the fields of `Sort`, on the root entity, then by its identifier: pages never overlap when sorted values are equal. An order already set on the query comes first.
- `sortFields` gives the DQL path of the sorted fields that are not those of the root entity: `['author' => 'a.name']`.
- `map` names the output DTO of the items, built with ObjectMapper. Without it, the page holds the entities: map them with `$page->withItems(...)`.
- `count: false` skips the count query: the response then has no total and no `last` link (see [Collections](../guides/collections.md#the-page-result)).
- The `QueryBuilder` given is left unchanged.

Queries with a join are paginated on the entities, not on the rows: a page of 30 holds 30 entities even when the join repeats them. Doctrine then needs one more query, so it is only used when the query has a join.

## Cursor pagination

On a route with `pagination: 'cursor'` (see [Collections](../guides/collections.md#cursor-pagination)), `QueryPaginator::paginateByCursor()` returns a `CursorPage`:

```php
/**
 * @return CursorPage<BookView>
 */
#[GetList('', pagination: 'cursor', sortable: ['title', 'publishedAt'], defaultSort: '-publishedAt')]
public function list(CursorPagination $pagination, Sort $sort, #[MapFilter] BookFilter $filter = new BookFilter()): CursorPage
{
    $query = $this->entityManager->createQueryBuilder()->select('b')->from(Book::class, 'b');
    $this->queryFilter->apply($query, $filter);

    return $this->queryPaginator->paginateByCursor($query, $pagination, $sort, BookView::class);
}
```

- It sorts the query like `paginate()`, ending with the identifier, and takes the same `map` and `sortFields`. There is no count.
- The cursor holds the values of the sorted fields of the last item, and the order it was built for. A cursor that cannot be read, or that was built for another sort, gives a `400` problem.
- The cursor is not signed. A client who changes it only moves inside the results allowed by the query.

:::danger[Rows with NULL in a sorted field are skipped]
A cursor page starts after the values of the last item: `WHERE title > :last`. In SQL, a comparison with `NULL` is never true, so the rows where a sorted field is `NULL` never appear in any page, without error.

Only make non-nullable fields sortable on a cursor route, including the default sort and the fields of `sortFields`. `ostrel:make:crud --pagination=cursor` leaves nullable fields out for this reason.
:::

## Limits

- Queries with several root entities, or whose root entity has a composite identifier, are refused.
- To be counted or paginated by cursor, the query must select its root entity, as `createQueryBuilder('b')` does. With `count: false`, a query selecting fields or `NEW` objects is paginated too, from Doctrine ORM 3.8.
- Text filters compare with `LOWER(field) LIKE LOWER(:value)`, starting with `%` for `Contains`: a plain index on the column is not used, and a large table is read in full. On PostgreSQL, a trigram index (`pg_trgm`) on `LOWER(field)` serves these filters.

The design is described in [ADR 0019](../adr/0019-doctrine-bridge.md) and [ADR 0022](../adr/0022-cursor-pagination.md).
