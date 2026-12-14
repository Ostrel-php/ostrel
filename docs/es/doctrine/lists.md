---
title: Listas con el bridge
description: Filtra, ordena y pagina una consulta Doctrine en pocas líneas.
source_blob: 4a6d5c26068e
---

Una [ruta de colección](../guides/collections.md) recibe una `Pagination`, un `Sort` y un DTO de filtro. El bridge de Doctrine los aplica a un `QueryBuilder` con dos servicios, `QueryFilter` y `QueryPaginator`, a los que llama el propio controlador:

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

`GET /books?author=Ursula%20K.%20Le%20Guin&year[gte]=1970&sort=-year` responde entonces:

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

Nada se aplica de forma implícita: la consulta sigue siendo tuya, con sus propios joins y condiciones. Una consulta que no encaja en el bridge sigue usando Doctrine directamente.

## Filtros

`QueryFilter::apply()` añade una condición a la consulta por cada propiedad del DTO de filtro:

| Valor de la propiedad | Condición |
|---|---|
| `null`, o una lista vacía | Ninguna |
| Una lista | `IN` |
| Cualquier otro | Igualdad |

`#[FilterBy]` cambia el operador, o el campo comparado:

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

| Petición | Condición |
|---|---|
| `?title=dune` | El título contiene `dune`, sin distinguir mayúsculas y minúsculas |
| `?author=Dan%20Simmons` | `a.name = 'Dan Simmons'` |
| `?year[gte]=1970&year[lte]=1979` | `b.year >= 1970 AND b.year <= 1979` |
| `?recent=1` | Ninguna: se deja al controlador |

### Operadores

| `FilterOperator` | Condición |
|---|---|
| `Equal` | `=`, o `IN` para una lista. El valor por defecto |
| `GreaterThan`, `GreaterThanOrEqual`, `LessThan`, `LessThanOrEqual` | `>`, `>=`, `<`, `<=` |
| `Contains` | El campo contiene el texto, sin distinguir mayúsculas y minúsculas |
| `StartsWith` | El campo empieza por el texto, sin distinguir mayúsculas y minúsculas |

`Contains` y `StartsWith` ignoran las mayúsculas y minúsculas en todas las bases de datos, y escapan los comodines `%` y `_` enviados por el cliente: `?title=%25` busca un título que contenga `%`. Un texto vacío no añade ninguna condición.

### Campos

- Una propiedad se compara con el campo del mismo nombre de la entidad raíz de la consulta. `field` indica otro, o un campo de un join con su alias: `a.name`.
- Las propiedades de un objeto anidado se aplican al campo de la propiedad que lo contiene: `year[gte]` filtra por `year`.
- Una propiedad con el nombre de una asociación, como `author`, se compara con el identificador de la entidad asociada: `?author=3`.
- `apply: false` deja una propiedad al controlador, como `recent` arriba:

  ```php
  $this->queryFilter->apply($query, $filter);
  if ($filter->recent) {
      $query->andWhere('b.year >= 1970');
  }
  ```

Un valor que la columna no puede contener, como un número fuera de rango, nunca coincide, en lugar de provocar un error de base de datos. Las columnas JSON no se pueden comparar, y se rechazan.

Una propiedad que no es un campo de la entidad es un error del desarrollador, que se notifica en la primera petición: todas las propiedades se comprueban en cada llamada, incluso sin valor.

El DTO de filtro solo describe la consulta: `#[FilterBy]` no tiene ningún efecto sin una llamada a `apply()`.

## Ordenación y paginación

`QueryPaginator::paginate()` ejecuta la consulta y devuelve una `Page`:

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

- La consulta se ordena por los campos de `Sort`, en la entidad raíz, y después por su identificador: las páginas nunca se solapan cuando los valores ordenados son iguales. Un orden ya definido en la consulta va primero.
- `sortFields` indica la ruta DQL de los campos ordenados que no son de la entidad raíz: `['author' => 'a.name']`.
- `map` indica el DTO de salida de los elementos, construido con ObjectMapper. Sin él, la página contiene las entidades: mapéalas con `$page->withItems(...)`.
- `count: false` omite la consulta de conteo: la respuesta no tiene entonces ni total ni enlace `last` (consulta [Colecciones](../guides/collections.md#el-resultado-page)).
- El `QueryBuilder` recibido no se modifica.

Las consultas con un join se paginan por entidades, no por filas: una página de 30 contiene 30 entidades aunque el join las repita. Doctrine necesita entonces una consulta más, por lo que solo se usa cuando la consulta tiene un join.

## Paginación por cursor

En una ruta con `pagination: 'cursor'` (consulta [Colecciones](../guides/collections.md#paginación-por-cursor)), `QueryPaginator::paginateByCursor()` devuelve una `CursorPage`:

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

- Ordena la consulta como `paginate()`, terminando por el identificador, y acepta los mismos `map` y `sortFields`. No hay conteo.
- El cursor contiene los valores de los campos ordenados del último elemento, y el orden para el que se construyó. Un cursor que no se puede leer, o que se construyó para otro orden, produce un problema `400`.
- El cursor no está firmado. Un cliente que lo modifica solo se desplaza dentro de los resultados que permite la consulta.

:::danger[Las filas con NULL en un campo ordenado se omiten]
Una página por cursor empieza después de los valores del último elemento: `WHERE title > :last`. En SQL, una comparación con `NULL` nunca es verdadera, así que las filas en las que un campo ordenado es `NULL` no aparecen en ninguna página, sin ningún error.

En una ruta por cursor, haz ordenables solo los campos no nullable, incluidos el orden por defecto y los campos de `sortFields`. `ostrel:make:crud --pagination=cursor` omite los campos nullable por este motivo.
:::

## Límites

- Se rechazan las consultas con varias entidades raíz, o cuya entidad raíz tiene un identificador compuesto.
- Para contarse o paginarse por cursor, la consulta debe seleccionar su entidad raíz, como hace `createQueryBuilder('b')`. Con `count: false`, una consulta que selecciona campos u objetos `NEW` también se pagina, a partir de Doctrine ORM 3.8.
- Los filtros de texto comparan con `LOWER(field) LIKE LOWER(:value)`, con un valor que empieza por `%` en `Contains`: no se usa un índice simple sobre la columna, y una tabla grande se lee entera. En PostgreSQL, un índice de trigramas (`pg_trgm`) sobre `LOWER(field)` sirve a estos filtros.

El diseño se describe en el [ADR 0019](../../adr/0019-doctrine-bridge.md) y el [ADR 0022](../../adr/0022-cursor-pagination.md).
