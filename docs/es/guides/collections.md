---
title: Colecciones
description: "Pagina, ordena y filtra listas con #[GetList]."
source_blob: 7d28ef38f8c6
---

Una ruta que devuelve una lista se declara con `#[GetList]`. Está paginada por defecto, y el cliente puede ordenarla y filtrarla.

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

El controlador recibe valores validados y construye la consulta él mismo. Con Doctrine, el [bridge de Doctrine](../doctrine/lists.md) los aplica a un query builder de tu repositorio.

## La respuesta

`GET /books?page=2&itemsPerPage=2` responde:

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

- Los enlaces son relativos al host, así que siguen funcionando detrás de un proxy. Conservan los demás parámetros de consulta, como los filtros y el orden.
- `first`, `prev`, `next` y `last` también se envían en una cabecera `Link` ([RFC 8288][rfc8288]).
- En XML, el elemento raíz es `<collection>`, con un elemento `<item>` por elemento.
- Una ruta `#[GetList]` siempre responde con este envoltorio, incluso sin paginación: en ese caso solo está presente `items`. Activar la paginación más adelante no rompe a los clientes.

## Paginación

El cliente elige la página con dos parámetros de consulta:

| Parámetro | Significado | Por defecto |
|---|---|---|
| `page` | Número de página, desde 1 | `1` |
| `itemsPerPage` | Tamaño de página | `30`, o el `itemsPerPage` de la ruta |

- Un tamaño de página superior al máximo, `500` por defecto, se reduce a ese máximo.
- Un número o un tamaño de página que no sea un entero positivo produce un problema `400`.
- Una página posterior a la última produce un `200` sin elementos.

El argumento `Pagination` contiene la página pedida por el cliente: `page`, `itemsPerPage`, y el `offset()` y el `limit()` de la consulta. Solo se puede pedir en una ruta `#[GetList]` paginada.

### El resultado `Page`

Una ruta paginada devuelve una `Page`, es decir, los elementos de la página junto con la paginación:

```php
return new Page($items, $pagination, totalItems: 95); // With a total
return new Page($items, $pagination);                 // Without a total
return Page::fromArray($allItems, $pagination);       // Slices a list held in memory
```

Contar los elementos de una tabla grande puede ser costoso. Sin total, la respuesta no tiene `totalItems`, ni `totalPages`, ni enlace `last`, y da un enlace `next` cuando la página está llena.

`$page->withItems($views)` devuelve la misma página con otros elementos, como DTO de salida construidos a partir de entidades. La opción `map` de `#[Serialize]` también se aplica a cada elemento:

```php
#[GetList('/books')]
#[Serialize(map: BookView::class)]
public function list(Pagination $pagination): Page
{
    return new Page($this->books->findPage($pagination), $pagination);
}
```

El PHPDoc `@return Page<BookView>` indica a [OpenAPI](openapi.md) el tipo de los elementos.

Una ruta paginada que devuelve algo distinto de una `Page` falla, en lugar de enviar una colección sin límite.

### Ajustes

| Argumento de `#[GetList]` | Significado | Por defecto |
|---|---|---|
| `pagination` | `true` para números de página, `'cursor'` para [cursores](#paginación-por-cursor), `false` para ninguna | `true` |
| `itemsPerPage` | Tamaño de página de la ruta | `ostrel.pagination.items_per_page` |

Con `pagination: false`, el controlador devuelve un array o cualquier iterable.

El tamaño de página por defecto, el máximo y los nombres de los parámetros se definen bajo `ostrel.pagination`. `max_items_per_page: false` elimina el máximo: solo tú puedes eliminarlo, nunca un cliente. Consulta [Configuración](../configuration.md).

## Paginación por cursor

Con números de página, una página lejana cuesta tanto como todas las filas anteriores, y una lista que cambia mientras se lee repite u omite elementos. Un cursor resuelve ambos problemas: la página empieza después del último elemento de la anterior.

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

`GET /books?itemsPerPage=2` responde:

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

- El cliente sigue los enlaces: un cursor es una cadena opaca, proporcionada por la respuesta anterior. Sin `cursor`, se devuelve la primera página.
- `itemsPerPage` funciona igual que con números de página. Un `cursor` vacío o que no sea una cadena produce un problema `400`.
- No hay total ni enlace `last`: un cliente no puede saltar a una página.
- `first`, `prev` y `next` también se envían en la cabecera `Link`.

El argumento `CursorPagination` contiene `cursor`, `null` para la primera página, e `itemsPerPage`. La ruta devuelve una `CursorPage`: los elementos, la paginación y los cursores de las páginas siguiente y anterior, `null` cuando no la hay.

```php
return new CursorPage($items, $pagination, next: $nextCursor, previous: $previousCursor);
```

Cómo se construye un cursor depende de ti. Con Doctrine, `QueryPaginator::paginateByCursor()` los construye: consulta [Listas con el bridge](../doctrine/lists.md#paginación-por-cursor). `withItems()` y la opción `map` de `#[Serialize]` funcionan igual que con `Page`.

El nombre del parámetro se define con `ostrel.pagination.cursor_parameter`.

## Ordenación

El cliente elige el orden con el parámetro `sort`, una lista de campos separados por comas. Un `-` delante indica orden descendente:

```
GET /books?sort=-year,title
```

La ruta declara los campos por los que el cliente puede ordenar, y opcionalmente un orden por defecto:

```php
#[GetList('/books', sortable: ['title', 'year'], defaultSort: '-year')]
```

El argumento `Sort` contiene el orden: el orden por defecto cuando el cliente no indica ninguno, o ningún campo. Es una lista de `SortField`, cada uno con un `field` y una [`\SortDirection`][sort-direction]:

```php
foreach ($sort as $field) {
    $query->addOrderBy('b.'.$field->field, \SortDirection::Descending === $field->direction ? 'DESC' : 'ASC');
}

$sort->direction('year'); // \SortDirection::Descending, or null when not sorted on
```

Un campo desconocido, un campo repetido o un valor mal formado produce un problema `400` que lista los campos ordenables:

```json
{
    "type": "about:blank",
    "title": "Bad Request",
    "status": 400,
    "detail": "The field \"price\" is not sortable. Sortable fields: \"title\", \"year\".",
    "instance": "urn:uuid:e7db0771-dcdf-419c-ac74-fff09cf32cfc"
}
```

- `Sort` solo se puede pedir en una ruta con campos `sortable`.
- La ordenación también funciona sin paginación.

:::caution
Los nombres de los campos vienen del cliente: asocia cada uno a una columna que tú elijas, como arriba, en lugar de insertarlo tal cual en una consulta. Solo los campos `sortable` pueden llegar al controlador.
:::

## Filtros

Un filtro es un DTO mapeado desde la query string por `#[MapFilter]`. Ostrel no define ningún lenguaje de filtros: las propiedades del DTO son los filtros.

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

- `#[MapFilter]` es el `#[MapQueryString]` de Symfony, con un estado `400` en lugar de `404` para los valores no válidos. Acepta los mismos argumentos.
- Symfony mapea listas (`tags[]=a&tags[]=b`) y objetos anidados (`price[gte]=10`), con `#[Assert\Valid]` en el DTO anidado.
- Los parámetros desconocidos se ignoran.
- El valor por defecto, `= new BookFilter()`, proporciona un filtro al controlador incluso cuando la query string está vacía.

Los parámetros de paginación y de ordenación están reservados: un filtro no puede tener una propiedad `page`, `itemsPerPage` o `sort`, ni `cursor` en una ruta por cursor, ni los nombres que hayas configurado. Esto se comprueba al compilar el contenedor, para los controladores registrados como servicios y para los handlers, con los nombres dados por `#[SerializedName]`. Un name converter del Serializer, como snake case, no se tiene en cuenta.

## En un DTO

En una [ruta declarada en un DTO](dto-routes.md), el DTO de filtro lleva la ruta `#[GetList]`:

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

El diseño se describe en el [ADR 0011](../../adr/0011-collections-and-pagination.md), el [ADR 0013](../../adr/0013-filtering-and-sorting.md) y el [ADR 0022](../../adr/0022-cursor-pagination.md).

[rfc8288]: https://www.rfc-editor.org/rfc/rfc8288
[sort-direction]: https://www.php.net/releases/8.6/en.php
