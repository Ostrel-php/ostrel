---
title: Collezioni
description: "Paginare, ordinare e filtrare le liste con #[GetList]."
source_blob: 7d28ef38f8c6
---

Una rotta che restituisce una lista si dichiara con `#[GetList]`. È paginata per impostazione predefinita, e il client può ordinarla e filtrarla.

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

Il controller riceve valori già validati e costruisce da sé la propria query. Con Doctrine, il [bridge Doctrine](../doctrine/lists.md) li applica a un query builder del tuo repository.

## La risposta

`GET /books?page=2&itemsPerPage=2` risponde:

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

- I link sono relativi all'host, quindi continuano a funzionare dietro un proxy. Mantengono gli altri parametri della query string, come i filtri e l'ordinamento.
- `first`, `prev`, `next` e `last` vengono inviati anche in un header `Link` ([RFC 8288][rfc8288]).
- In XML, l'elemento radice è `<collection>`, con un elemento `<item>` per ogni elemento.
- Una rotta `#[GetList]` risponde sempre con questo involucro, anche senza paginazione: in quel caso è presente solo `items`. Attivare la paginazione in seguito non rompe i client.

## Paginazione

Il client sceglie la pagina con due parametri della query string:

| Parametro | Significato | Predefinito |
|---|---|---|
| `page` | Numero di pagina, a partire da 1 | `1` |
| `itemsPerPage` | Dimensione della pagina | `30`, o l'`itemsPerPage` della rotta |

- Una dimensione della pagina superiore al massimo, `500` per impostazione predefinita, viene ridotta a quel valore.
- Un numero di pagina o una dimensione della pagina che non sia un intero positivo produce un problema `400`.
- Una pagina oltre l'ultima produce `200` senza elementi.

L'argomento `Pagination` contiene la pagina richiesta dal client: `page`, `itemsPerPage`, e l'`offset()` e il `limit()` della query. Può essere richiesto solo su una rotta `#[GetList]` paginata.

### Il risultato `Page`

Una rotta paginata restituisce una `Page`, cioè gli elementi della pagina insieme alla paginazione:

```php
return new Page($items, $pagination, totalItems: 95); // With a total
return new Page($items, $pagination);                 // Without a total
return Page::fromArray($allItems, $pagination);       // Slices a list held in memory
```

Contare gli elementi di una tabella grande può essere costoso. Senza un totale, la risposta non ha `totalItems`, `totalPages` né il link `last`, e fornisce un link `next` quando la pagina è piena.

`$page->withItems($views)` restituisce la stessa pagina con altri elementi, ad esempio DTO di output costruiti a partire dalle entità. Anche l'opzione `map` di `#[Serialize]` si applica a ogni elemento:

```php
#[GetList('/books')]
#[Serialize(map: BookView::class)]
public function list(Pagination $pagination): Page
{
    return new Page($this->books->findPage($pagination), $pagination);
}
```

Il PHPDoc `@return Page<BookView>` fornisce a [OpenAPI](openapi.md) il tipo degli elementi.

Una rotta paginata che restituisce qualcosa di diverso da una `Page` fallisce, invece di inviare una collezione senza limiti.

### Impostazioni

| Argomento di `#[GetList]` | Significato | Predefinito |
|---|---|---|
| `pagination` | `true` per i numeri di pagina, `'cursor'` per i [cursori](#paginazione-per-cursore), `false` per nessuna paginazione | `true` |
| `itemsPerPage` | Dimensione della pagina della rotta | `ostrel.pagination.items_per_page` |

Con `pagination: false`, il controller restituisce un array o un qualsiasi iterabile.

La dimensione predefinita della pagina, il massimo e i nomi dei parametri si impostano sotto `ostrel.pagination`. `max_items_per_page: false` rimuove il massimo: solo tu puoi rimuoverlo, un client mai. Vedi [Configurazione](../configuration.md).

## Paginazione per cursore

Con i numeri di pagina, una pagina lontana costa quanto tutte le righe che la precedono, e una lista che cambia mentre viene letta ripete o salta degli elementi. Un cursore risolve entrambi i problemi: la pagina inizia dopo l'ultimo elemento della precedente.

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

`GET /books?itemsPerPage=2` risponde:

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

- Il client segue i link: un cursore è una stringa opaca, fornita dalla risposta precedente. Senza `cursor`, viene restituita la prima pagina.
- `itemsPerPage` funziona come con i numeri di pagina. Un `cursor` vuoto o che non sia una stringa produce un problema `400`.
- Non c'è né totale né link `last`: un client non può saltare a una pagina.
- `first`, `prev` e `next` vengono inviati anche nell'header `Link`.

L'argomento `CursorPagination` contiene `cursor`, `null` per la prima pagina, e `itemsPerPage`. La rotta restituisce una `CursorPage`: gli elementi, la paginazione e i cursori della pagina successiva e di quella precedente, `null` quando non esistono.

```php
return new CursorPage($items, $pagination, next: $nextCursor, previous: $previousCursor);
```

Il modo in cui un cursore viene costruito spetta a te. Con Doctrine, è `QueryPaginator::paginateByCursor()` a costruirli: vedi [Liste con il bridge](../doctrine/lists.md#paginazione-per-cursore). `withItems()` e l'opzione `map` di `#[Serialize]` funzionano come con `Page`.

Il nome del parametro si imposta con `ostrel.pagination.cursor_parameter`.

## Ordinamento

Il client sceglie l'ordine con il parametro `sort`, una lista di campi separati da virgole. Un `-` iniziale indica l'ordine decrescente:

```
GET /books?sort=-year,title
```

La rotta dichiara i campi su cui il client può ordinare, e un ordine predefinito facoltativo:

```php
#[GetList('/books', sortable: ['title', 'year'], defaultSort: '-year')]
```

L'argomento `Sort` contiene l'ordine: quello predefinito quando il client non ne indica alcuno, oppure nessun campo. È una lista di `SortField`, ciascuno con un `field` e una [`\SortDirection`][sort-direction]:

```php
foreach ($sort as $field) {
    $query->addOrderBy('b.'.$field->field, \SortDirection::Descending === $field->direction ? 'DESC' : 'ASC');
}

$sort->direction('year'); // \SortDirection::Descending, or null when not sorted on
```

Un campo sconosciuto, un campo indicato due volte o un valore malformato produce un problema `400` che elenca i campi ordinabili:

```json
{
    "type": "about:blank",
    "title": "Bad Request",
    "status": 400,
    "detail": "The field \"price\" is not sortable. Sortable fields: \"title\", \"year\".",
    "instance": "urn:uuid:e7db0771-dcdf-419c-ac74-fff09cf32cfc"
}
```

- `Sort` può essere richiesto solo su una rotta con campi `sortable`.
- L'ordinamento funziona anche senza paginazione.

:::caution
I nomi dei campi provengono dal client: associa ciascuno a una colonna scelta da te, come sopra, invece di inserirlo così com'è in una query. Solo i campi `sortable` possono arrivare al controller.
:::

## Filtri

Un filtro è un DTO mappato dalla query string tramite `#[MapFilter]`. Ostrel non definisce alcun linguaggio di filtro: le proprietà del DTO sono i filtri.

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

- `#[MapFilter]` è il `#[MapQueryString]` di Symfony, con uno stato `400` per i valori non validi invece di `404`. Accetta gli stessi argomenti.
- Symfony mappa le liste (`tags[]=a&tags[]=b`) e gli oggetti annidati (`price[gte]=10`), con `#[Assert\Valid]` sul DTO annidato.
- I parametri sconosciuti vengono ignorati.
- Il valore predefinito, `= new BookFilter()`, fornisce un filtro al controller anche quando la query string è vuota.

I parametri di paginazione e di ordinamento sono riservati: un filtro non può avere una proprietà `page`, `itemsPerPage` o `sort`, né `cursor` su una rotta a cursore, né i nomi che hai configurato. Questo viene verificato alla compilazione del container, per i controller registrati come servizi e per gli handler, con i nomi dati da `#[SerializedName]`. Un name converter del Serializer, come lo snake case, non viene preso in considerazione.

## Su un DTO

Su una [rotta dichiarata su un DTO](dto-routes.md), è il DTO del filtro a portare la rotta `#[GetList]`:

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

La progettazione è descritta nell'[ADR 0011](../../adr/0011-collections-and-pagination.md), nell'[ADR 0013](../../adr/0013-filtering-and-sorting.md) e nell'[ADR 0022](../../adr/0022-cursor-pagination.md).

[rfc8288]: https://www.rfc-editor.org/rfc/rfc8288
[sort-direction]: https://www.php.net/releases/8.6/en.php
