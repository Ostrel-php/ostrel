---
title: Collections
description: "Listen mit #[GetList] paginieren, sortieren und filtern."
source_blob: 7d28ef38f8c6
---

Eine Route, die eine Liste zurückgibt, wird mit `#[GetList]` deklariert. Sie ist standardmäßig paginiert und kann vom Client sortiert und gefiltert werden.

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

Der Controller erhält validierte Werte und baut seine Abfrage selbst. Mit Doctrine wendet die [Doctrine-Bridge](../doctrine/lists.md) sie auf einen Query Builder deines Repositorys an.

## Die Antwort

`GET /books?page=2&itemsPerPage=2` antwortet:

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

- Die Links sind relativ zum Host und funktionieren daher auch hinter einem Proxy. Sie behalten die übrigen Query-Parameter bei, etwa Filter und die Sortierreihenfolge.
- `first`, `prev`, `next` und `last` werden außerdem in einem `Link`-Header gesendet ([RFC 8288][rfc8288]).
- In XML ist das Wurzelelement `<collection>`, mit einem `<item>`-Element pro Eintrag.
- Eine `#[GetList]`-Route antwortet immer mit dieser Hülle, auch ohne Paginierung: Dann ist nur `items` vorhanden. Wird die Paginierung später aktiviert, bricht das keine Clients.

## Paginierung

Der Client wählt die Seite mit zwei Query-Parametern:

| Parameter | Bedeutung | Standard |
|---|---|---|
| `page` | Seitennummer, ab 1 | `1` |
| `itemsPerPage` | Seitengröße | `30` oder das `itemsPerPage` der Route |

- Eine Seitengröße über dem Maximum, standardmäßig `500`, wird auf dieses herabgesetzt.
- Eine Seitennummer oder Seitengröße, die keine positive Ganzzahl ist, ergibt ein `400`-Problem.
- Eine Seite nach der letzten ergibt `200` ohne Einträge.

Das Argument `Pagination` enthält die vom Client angeforderte Seite: `page`, `itemsPerPage` sowie `offset()` und `limit()` der Abfrage. Es kann nur auf einer paginierten `#[GetList]`-Route angefordert werden.

### Das Ergebnis `Page`

Eine paginierte Route gibt eine `Page` zurück, also die Einträge der Seite mitsamt der Paginierung:

```php
return new Page($items, $pagination, totalItems: 95); // With a total
return new Page($items, $pagination);                 // Without a total
return Page::fromArray($allItems, $pagination);       // Slices a list held in memory
```

Die Einträge einer großen Tabelle zu zählen kann teuer sein. Ohne Gesamtzahl enthält die Antwort weder `totalItems` noch `totalPages` noch einen `last`-Link und liefert einen `next`-Link, wenn die Seite voll ist.

`$page->withItems($views)` gibt dieselbe Seite mit anderen Einträgen zurück, etwa mit aus Entitäten erzeugten Ausgabe-DTOs. Die Option `map` von `#[Serialize]` wird ebenfalls auf jeden Eintrag angewendet:

```php
#[GetList('/books')]
#[Serialize(map: BookView::class)]
public function list(Pagination $pagination): Page
{
    return new Page($this->books->findPage($pagination), $pagination);
}
```

Das PHPDoc `@return Page<BookView>` teilt [OpenAPI](openapi.md) den Typ der Einträge mit.

Eine paginierte Route, die etwas anderes als eine `Page` zurückgibt, schlägt fehl, statt eine Collection ohne Begrenzung zu senden.

### Einstellungen

| Argument von `#[GetList]` | Bedeutung | Standard |
|---|---|---|
| `pagination` | `true` für Seitennummern, `'cursor'` für [Cursor](#cursor-paginierung), `false` für keine | `true` |
| `itemsPerPage` | Seitengröße der Route | `ostrel.pagination.items_per_page` |

Mit `pagination: false` gibt der Controller ein Array oder ein beliebiges Iterable zurück.

Die Standardseitengröße, das Maximum und die Namen der Parameter werden unter `ostrel.pagination` festgelegt. `max_items_per_page: false` hebt das Maximum auf: Nur du kannst es aufheben, ein Client niemals. Siehe [Konfiguration](../configuration.md).

## Cursor-Paginierung

Mit Seitennummern kostet eine tiefe Seite so viel wie alle Zeilen davor, und eine Liste, die sich während des Lesens ändert, wiederholt oder überspringt Einträge. Ein Cursor löst beides: Die Seite beginnt nach dem letzten Eintrag der vorherigen.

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

`GET /books?itemsPerPage=2` antwortet:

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

- Der Client folgt den Links: Ein Cursor ist ein opaker String, den die vorherige Antwort liefert. Ohne `cursor` wird die erste Seite zurückgegeben.
- `itemsPerPage` funktioniert wie bei Seitennummern. Ein `cursor`, der leer oder kein String ist, ergibt ein `400`-Problem.
- Es gibt keine Gesamtzahl und keinen `last`-Link: Ein Client kann nicht zu einer bestimmten Seite springen.
- `first`, `prev` und `next` werden außerdem im `Link`-Header gesendet.

Das Argument `CursorPagination` enthält `cursor`, `null` für die erste Seite, und `itemsPerPage`. Die Route gibt eine `CursorPage` zurück: die Einträge, die Paginierung und die Cursor der nächsten und der vorherigen Seite, jeweils `null`, wenn es keine gibt.

```php
return new CursorPage($items, $pagination, next: $nextCursor, previous: $previousCursor);
```

Wie ein Cursor gebildet wird, liegt bei dir. Mit Doctrine bildet `QueryPaginator::paginateByCursor()` die Cursor: siehe [Listen mit der Bridge](../doctrine/lists.md#cursor-paginierung). `withItems()` und die Option `map` von `#[Serialize]` funktionieren wie bei `Page`.

Der Name des Parameters wird mit `ostrel.pagination.cursor_parameter` festgelegt.

## Sortierung

Der Client wählt die Reihenfolge mit dem Parameter `sort`, einer kommagetrennten Liste von Feldern. Ein vorangestelltes `-` bedeutet absteigend:

```
GET /books?sort=-year,title
```

Die Route deklariert die Felder, nach denen der Client sortieren darf, und optional eine Standardreihenfolge:

```php
#[GetList('/books', sortable: ['title', 'year'], defaultSort: '-year')]
```

Das Argument `Sort` enthält die Reihenfolge: die Standardreihenfolge, wenn der Client keine angibt, oder gar kein Feld. Es ist eine Liste von `SortField`, jeweils mit einem `field` und einer [`\SortDirection`][sort-direction]:

```php
foreach ($sort as $field) {
    $query->addOrderBy('b.'.$field->field, \SortDirection::Descending === $field->direction ? 'DESC' : 'ASC');
}

$sort->direction('year'); // \SortDirection::Descending, or null when not sorted on
```

Ein unbekanntes Feld, ein doppelt angegebenes Feld oder ein fehlerhafter Wert ergibt ein `400`-Problem, das die sortierbaren Felder auflistet:

```json
{
    "type": "about:blank",
    "title": "Bad Request",
    "status": 400,
    "detail": "The field \"price\" is not sortable. Sortable fields: \"title\", \"year\".",
    "instance": "urn:uuid:e7db0771-dcdf-419c-ac74-fff09cf32cfc"
}
```

- `Sort` kann nur auf einer Route mit `sortable`-Feldern angefordert werden.
- Die Sortierung funktioniert auch ohne Paginierung.

:::caution
Die Feldnamen stammen vom Client: Ordne jedem eine Spalte deiner Wahl zu, wie oben gezeigt, statt ihn unverändert in eine Abfrage einzufügen. Nur die `sortable`-Felder können den Controller erreichen.
:::

## Filter

Ein Filter ist ein DTO, das `#[MapFilter]` aus dem Query-String befüllt. Ostrel definiert keine Filtersprache: Die Eigenschaften des DTOs sind die Filter.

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

- `#[MapFilter]` ist das Symfony-Attribut `#[MapQueryString]`, mit dem Status `400` statt `404` für ungültige Werte. Es akzeptiert dieselben Argumente.
- Symfony befüllt Listen (`tags[]=a&tags[]=b`) und verschachtelte Objekte (`price[gte]=10`), mit `#[Assert\Valid]` auf dem verschachtelten DTO.
- Unbekannte Parameter werden ignoriert.
- Der Standardwert `= new BookFilter()` gibt dem Controller auch dann einen Filter, wenn der Query-String leer ist.

Die Parameter für Paginierung und Sortierung sind reserviert: Ein Filter darf keine Eigenschaft `page`, `itemsPerPage` oder `sort` haben, auf einer Cursor-Route auch kein `cursor` und auch keine mit den von dir konfigurierten Namen. Das wird beim Kompilieren des Containers geprüft, für die als Services registrierten Controller und für die Handler, mit den durch `#[SerializedName]` angegebenen Namen. Ein Name Converter des Serializers, etwa für Snake Case, wird nicht berücksichtigt.

## Auf einem DTO

Bei einer [auf einem DTO deklarierten Route](dto-routes.md) trägt das Filter-DTO die `#[GetList]`-Route:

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

Das Design ist in [ADR 0011](../../adr/0011-collections-and-pagination.md), [ADR 0013](../../adr/0013-filtering-and-sorting.md) und [ADR 0022](../../adr/0022-cursor-pagination.md) beschrieben.

[rfc8288]: https://www.rfc-editor.org/rfc/rfc8288
[sort-direction]: https://www.php.net/releases/8.6/en.php
