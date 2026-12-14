---
title: Liste con il bridge
description: Filtrare, ordinare e paginare una query Doctrine in poche righe.
source_blob: 4a6d5c26068e
---

Una [rotta di collezione](../guides/collections.md) riceve una `Pagination`, un `Sort` e un DTO di filtro. Il bridge Doctrine li applica a un `QueryBuilder` con due servizi, `QueryFilter` e `QueryPaginator`, che il controller chiama da sé:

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

`GET /books?author=Ursula%20K.%20Le%20Guin&year[gte]=1970&sort=-year` risponde quindi:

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

Nulla viene applicato implicitamente: la query resta tua, con le proprie join e condizioni. Una query che non si adatta al bridge continua a usare Doctrine direttamente.

## Filtri

`QueryFilter::apply()` aggiunge una condizione alla query per ogni proprietà del DTO di filtro:

| Valore della proprietà | Condizione |
|---|---|
| `null`, o una lista vuota | Nessuna |
| Una lista | `IN` |
| Qualsiasi altro valore | Uguaglianza |

`#[FilterBy]` cambia l'operatore, o il campo confrontato:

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

| Richiesta | Condizione |
|---|---|
| `?title=dune` | Il titolo contiene `dune`, senza distinzione tra maiuscole e minuscole |
| `?author=Dan%20Simmons` | `a.name = 'Dan Simmons'` |
| `?year[gte]=1970&year[lte]=1979` | `b.year >= 1970 AND b.year <= 1979` |
| `?recent=1` | Nessuna: lasciata al controller |

### Operatori

| `FilterOperator` | Condizione |
|---|---|
| `Equal` | `=`, o `IN` per una lista. È il valore predefinito |
| `GreaterThan`, `GreaterThanOrEqual`, `LessThan`, `LessThanOrEqual` | `>`, `>=`, `<`, `<=` |
| `Contains` | Il campo contiene il testo, senza distinzione tra maiuscole e minuscole |
| `StartsWith` | Il campo inizia con il testo, senza distinzione tra maiuscole e minuscole |

`Contains` e `StartsWith` ignorano maiuscole e minuscole su ogni database, e fanno l'escape dei caratteri jolly `%` e `_` inviati dal client: `?title=%25` cerca un titolo che contiene `%`. Un testo vuoto non aggiunge alcuna condizione.

### Campi

- Una proprietà viene confrontata con il campo omonimo dell'entità radice della query. `field` ne indica un altro, oppure un campo di una join con il suo alias: `a.name`.
- Le proprietà di un oggetto annidato si applicano al campo della proprietà che lo contiene: `year[gte]` filtra su `year`.
- Una proprietà che porta il nome di un'associazione, come `author`, viene confrontata con l'identificativo dell'entità associata: `?author=3`.
- `apply: false` lascia una proprietà al controller, come `recent` sopra:

  ```php
  $this->queryFilter->apply($query, $filter);
  if ($filter->recent) {
      $query->andWhere('b.year >= 1970');
  }
  ```

Un valore che la colonna non può contenere, come un numero fuori intervallo, non corrisponde mai, invece di causare un errore del database. Le colonne JSON non possono essere confrontate, e vengono rifiutate.

Una proprietà che non è un campo dell'entità è un errore dello sviluppatore, segnalato alla prima richiesta: ogni proprietà viene verificata a ogni chiamata, anche senza valore.

Il DTO di filtro descrive soltanto la query: `#[FilterBy]` non ha alcun effetto senza una chiamata ad `apply()`.

## Ordinamento e paginazione

`QueryPaginator::paginate()` esegue la query e restituisce una `Page`:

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

- La query viene ordinata in base ai campi di `Sort`, sull'entità radice, poi in base al suo identificativo: le pagine non si sovrappongono mai quando i valori ordinati sono uguali. Un ordinamento già impostato sulla query viene prima.
- `sortFields` fornisce il percorso DQL dei campi ordinati che non appartengono all'entità radice: `['author' => 'a.name']`.
- `map` indica il DTO di output degli elementi, costruito con ObjectMapper. Senza di esso, la pagina contiene le entità: mappale con `$page->withItems(...)`.
- `count: false` salta la query di conteggio: la risposta non ha allora né totale né link `last` (vedi [Collezioni](../guides/collections.md#il-risultato-page)).
- Il `QueryBuilder` passato resta invariato.

Le query con una join vengono paginate sulle entità, non sulle righe: una pagina di 30 contiene 30 entità anche quando la join le ripete. Doctrine richiede allora una query in più, quindi questo meccanismo viene usato solo quando la query ha una join.

## Paginazione per cursore

Su una rotta con `pagination: 'cursor'` (vedi [Collezioni](../guides/collections.md#paginazione-per-cursore)), `QueryPaginator::paginateByCursor()` restituisce una `CursorPage`:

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

- Ordina la query come `paginate()`, terminando con l'identificativo, e accetta gli stessi `map` e `sortFields`. Non c'è alcun conteggio.
- Il cursore contiene i valori dei campi ordinati dell'ultimo elemento, e l'ordinamento per cui è stato costruito. Un cursore che non può essere letto, o che è stato costruito per un altro ordinamento, produce un problema `400`.
- Il cursore non è firmato. Un client che lo modifica si sposta soltanto all'interno dei risultati consentiti dalla query.

:::danger[Le righe con NULL in un campo ordinato vengono saltate]
Una pagina a cursore inizia dopo i valori dell'ultimo elemento: `WHERE title > :last`. In SQL, un confronto con `NULL` non è mai vero, quindi le righe in cui un campo ordinato è `NULL` non compaiono in nessuna pagina, senza alcun errore.

Rendi ordinabili su una rotta a cursore solo i campi non nullable, compresi l'ordinamento predefinito e i campi di `sortFields`. `ostrel:make:crud --pagination=cursor` esclude i campi nullable per questo motivo.
:::

## Limiti

- Le query con più entità radice, o la cui entità radice ha un identificativo composito, vengono rifiutate.
- Per essere contata o paginata per cursore, la query deve selezionare la sua entità radice, come fa `createQueryBuilder('b')`. Con `count: false`, anche una query che seleziona dei campi o degli oggetti `NEW` viene paginata, a partire da Doctrine ORM 3.8.
- I filtri di testo confrontano con `LOWER(field) LIKE LOWER(:value)`, con un valore che inizia con `%` per `Contains`: un indice semplice sulla colonna non viene usato, e una tabella grande viene letta per intero. Su PostgreSQL, un indice a trigrammi (`pg_trgm`) su `LOWER(field)` serve questi filtri.

La progettazione è descritta nell'[ADR 0019](../../adr/0019-doctrine-bridge.md) e nell'[ADR 0022](../../adr/0022-cursor-pagination.md).
