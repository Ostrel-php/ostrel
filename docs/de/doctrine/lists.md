---
title: Listen mit der Bridge
description: Eine Doctrine-Abfrage in wenigen Zeilen filtern, sortieren und paginieren.
source_blob: 4a6d5c26068e
---

Eine [Collection-Route](../guides/collections.md) erhält eine `Pagination`, ein `Sort` und ein Filter-DTO. Die Doctrine-Bridge wendet sie mit zwei Services, `QueryFilter` und `QueryPaginator`, die der Controller selbst aufruft, auf einen `QueryBuilder` an:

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

`GET /books?author=Ursula%20K.%20Le%20Guin&year[gte]=1970&sort=-year` antwortet dann:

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

Nichts wird implizit angewendet: Die Abfrage bleibt deine, mit eigenen Joins und Bedingungen. Eine Abfrage, die nicht zur Bridge passt, nutzt Doctrine weiterhin direkt.

## Filter

`QueryFilter::apply()` fügt der Abfrage für jede Eigenschaft des Filter-DTOs eine Bedingung hinzu:

| Wert der Eigenschaft | Bedingung |
|---|---|
| `null` oder eine leere Liste | Keine |
| Eine Liste | `IN` |
| Alles andere | Gleichheit |

`#[FilterBy]` ändert den Operator oder das verglichene Feld:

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

| Anfrage | Bedingung |
|---|---|
| `?title=dune` | Der Titel enthält `dune`, unabhängig von Groß- und Kleinschreibung |
| `?author=Dan%20Simmons` | `a.name = 'Dan Simmons'` |
| `?year[gte]=1970&year[lte]=1979` | `b.year >= 1970 AND b.year <= 1979` |
| `?recent=1` | Keine: dem Controller überlassen |

### Operatoren

| `FilterOperator` | Bedingung |
|---|---|
| `Equal` | `=` oder `IN` für eine Liste. Der Standard |
| `GreaterThan`, `GreaterThanOrEqual`, `LessThan`, `LessThanOrEqual` | `>`, `>=`, `<`, `<=` |
| `Contains` | Das Feld enthält den Text, unabhängig von Groß- und Kleinschreibung |
| `StartsWith` | Das Feld beginnt mit dem Text, unabhängig von Groß- und Kleinschreibung |

`Contains` und `StartsWith` ignorieren Groß- und Kleinschreibung auf jeder Datenbank und maskieren die vom Client gesendeten Platzhalter `%` und `_`: `?title=%25` sucht nach einem Titel, der `%` enthält. Ein leerer Text fügt keine Bedingung hinzu.

### Felder

- Eine Eigenschaft wird mit dem gleichnamigen Feld der Wurzelentität der Abfrage verglichen. `field` nennt ein anderes, oder ein Feld eines Joins mit dessen Alias: `a.name`.
- Die Eigenschaften eines verschachtelten Objekts gelten für das Feld der Eigenschaft, die es enthält: `year[gte]` filtert auf `year`.
- Eine nach einer Assoziation benannte Eigenschaft, etwa `author`, wird mit dem Bezeichner der zugeordneten Entität verglichen: `?author=3`.
- `apply: false` überlässt eine Eigenschaft dem Controller, wie `recent` oben:

  ```php
  $this->queryFilter->apply($query, $filter);
  if ($filter->recent) {
      $query->andWhere('b.year >= 1970');
  }
  ```

Ein Wert, den die Spalte nicht aufnehmen kann, etwa eine Zahl außerhalb des Wertebereichs, passt nie, statt einen Datenbankfehler auszulösen. JSON-Spalten lassen sich nicht vergleichen und werden abgelehnt.

Eine Eigenschaft, die kein Feld der Entität ist, ist ein Fehler des Entwicklers und wird bei der ersten Anfrage gemeldet: Jede Eigenschaft wird bei jedem Aufruf geprüft, auch ohne Wert.

Das Filter-DTO beschreibt nur die Abfrage: `#[FilterBy]` hat ohne einen Aufruf von `apply()` keine Wirkung.

## Sortierung und Paginierung

`QueryPaginator::paginate()` führt die Abfrage aus und gibt eine `Page` zurück:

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

- Die Abfrage wird nach den Feldern von `Sort` auf der Wurzelentität sortiert, danach nach ihrem Bezeichner: Seiten überschneiden sich nie, wenn sortierte Werte gleich sind. Eine bereits in der Abfrage gesetzte Reihenfolge kommt zuerst.
- `sortFields` gibt den DQL-Pfad der sortierten Felder an, die nicht zur Wurzelentität gehören: `['author' => 'a.name']`.
- `map` nennt das Ausgabe-DTO der Einträge, erzeugt mit dem ObjectMapper. Ohne diese Option enthält die Seite die Entitäten: Bilde sie mit `$page->withItems(...)` ab.
- `count: false` überspringt die Zählabfrage: Die Antwort hat dann weder eine Gesamtzahl noch einen `last`-Link (siehe [Collections](../guides/collections.md#das-ergebnis-page)).
- Der übergebene `QueryBuilder` bleibt unverändert.

Abfragen mit einem Join werden nach Entitäten paginiert, nicht nach Zeilen: Eine Seite mit 30 Einträgen enthält 30 Entitäten, auch wenn der Join sie wiederholt. Doctrine braucht dafür eine zusätzliche Abfrage, daher wird dies nur verwendet, wenn die Abfrage einen Join enthält.

## Cursor-Paginierung

Auf einer Route mit `pagination: 'cursor'` (siehe [Collections](../guides/collections.md#cursor-paginierung)) gibt `QueryPaginator::paginateByCursor()` eine `CursorPage` zurück:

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

- Sie sortiert die Abfrage wie `paginate()`, zuletzt nach dem Bezeichner, und akzeptiert dieselben Optionen `map` und `sortFields`. Es gibt keine Zählabfrage.
- Der Cursor enthält die Werte der sortierten Felder des letzten Eintrags sowie die Reihenfolge, für die er gebildet wurde. Ein Cursor, der sich nicht lesen lässt oder für eine andere Sortierung gebildet wurde, ergibt ein `400`-Problem.
- Der Cursor ist nicht signiert. Ein Client, der ihn ändert, bewegt sich nur innerhalb der Ergebnisse, die die Abfrage zulässt.

:::danger[Zeilen mit NULL in einem sortierten Feld werden übersprungen]
Eine Cursor-Seite beginnt nach den Werten des letzten Eintrags: `WHERE title > :last`. In SQL ist ein Vergleich mit `NULL` nie wahr, daher erscheinen die Zeilen, in denen ein sortiertes Feld `NULL` ist, auf keiner Seite, und zwar ohne Fehler.

Mache auf einer Cursor-Route nur nicht nullbare Felder sortierbar, auch in der Standardsortierung und in den Feldern von `sortFields`. `ostrel:make:crud --pagination=cursor` lässt nullbare Felder aus diesem Grund weg.
:::

## Grenzen

- Abfragen mit mehreren Wurzelentitäten oder deren Wurzelentität einen zusammengesetzten Bezeichner hat, werden abgelehnt.
- Um gezählt oder per Cursor paginiert zu werden, muss die Abfrage ihre Wurzelentität auswählen, wie es `createQueryBuilder('b')` tut. Mit `count: false` wird ab Doctrine ORM 3.8 auch eine Abfrage paginiert, die Felder oder `NEW`-Objekte auswählt.
- Textfilter vergleichen mit `LOWER(field) LIKE LOWER(:value)`, bei `Contains` mit einem führenden `%`: Ein einfacher Index auf der Spalte wird nicht genutzt, und eine große Tabelle wird vollständig gelesen. Unter PostgreSQL bedient ein Trigramm-Index (`pg_trgm`) auf `LOWER(field)` diese Filter.

Das Design ist in [ADR 0019](../../adr/0019-doctrine-bridge.md) und [ADR 0022](../../adr/0022-cursor-pagination.md) beschrieben.
