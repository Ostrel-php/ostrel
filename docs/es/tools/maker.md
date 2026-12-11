---
title: Comandos maker
description: Genera controladores, DTO, filtros, handlers y API CRUD completas.
source_blob: fa1a66d86a53
---

Ostrel genera PHP simple que pertenece a tu aplicación: sin clase base y sin nada generado en tiempo de ejecución. Los comandos se basan en [MakerBundle][maker-bundle] y solo existen cuando está instalado:

```bash
composer require --dev symfony/maker-bundle
```

| Comando | Genera |
|---|---|
| `ostrel:make:crud` | Todas las clases que exponen una entidad Doctrine |
| `ostrel:make:controller` | Un controlador con una ruta de Ostrel |
| `ostrel:make:dto` | Un DTO de entrada, parcial o de salida |
| `ostrel:make:filter` | El DTO de filtro de una colección |
| `ostrel:make:handler` | Un handler, y su ruta en un DTO de entrada |

Ejecuta un comando sin argumentos para responder a sus preguntas una por una. Un archivo existente nunca se sobrescribe.

## `ostrel:make:crud`

Expone una entidad Doctrine mediante seis operaciones:

```bash
php bin/console ostrel:make:crud Book --path=/books
```

| Operación | Ruta | Éxito |
|---|---|---|
| Listar, con filtros, ordenación y paginación | `#[GetList('')]` | `200` |
| Leer | `#[Get('/{id:book<\d+>}')]` | `200` |
| Crear | `#[Post('', status: 201)]` | `201` |
| Reemplazar | `#[Put('/{id:book<\d+>}')]` | `200` |
| Actualización parcial | `#[Patch('/{id:book<\d+>}')]` | `200` |
| Eliminar | `#[Delete('/{id:book<\d+>}')]` | `204` |

Los archivos:

```
src/Controller/BookController.php
src/Dto/Book/CreateBook.php
src/Dto/Book/ReplaceBook.php
src/Dto/Book/UpdateBook.php
src/Dto/Book/BookView.php
src/Filter/BookFilter.php
```

El controlador usa Doctrine y el [bridge de Doctrine](../doctrine/lists.md): la entidad se carga desde el path, ObjectMapper copia los valores entre la entidad y los DTO, y la lista pasa por `QueryFilter` y `QueryPaginator`. Esta es su lista:

```php
/**
 * @return Page<BookView>
 */
#[GetList('', sortable: ['id', 'title', 'year', 'subtitle'], defaultSort: 'id')]
public function list(Pagination $pagination, Sort $sort, #[MapFilter] BookFilter $filter = new BookFilter()): Page
{
    $query = $this->entityManager->createQueryBuilder()->select('e')->from(Book::class, 'e');
    $this->queryFilter->apply($query, $filter);

    return $this->queryPaginator->paginate($query, $pagination, $sort, BookView::class);
}
```

- Los campos vienen de la entidad. El identificador solo está en el DTO de salida, y la columna de Doctrine decide si un campo es obligatorio; su longitud produce una restricción `Length`.
- El payload `UpdateBook` sigue las reglas de las [actualizaciones parciales](../guides/partial-updates.md).
- La lista filtra por igualdad y ordena por todas las columnas salvo las JSON. Cambia los operadores con `#[FilterBy]`.
- Las asociaciones todavía no se generan: el comando lista las propiedades que ha omitido.
- Se rechazan las entidades con un identificador compuesto, o identificadas por una asociación.

:::caution
Los DTO contienen todas las propiedades de la entidad. Quita las que los clientes no deben leer ni escribir, y protege las rutas: no se genera ningún control de acceso.
:::

### `--pagination=cursor`

Pagina la lista por cursor en lugar de por número de página (consulta [Paginación por cursor](../guides/collections.md#paginación-por-cursor)):

```bash
php bin/console ostrel:make:crud Book --pagination=cursor
```

La lista recibe entonces una `CursorPagination`, devuelve una `CursorPage` y llama a `paginateByCursor()`. Los campos nullable no son ordenables: las filas en las que un campo ordenado es `NULL` se omitirían.

### `--api-version`

Sirve las rutas en una [versión de la API](../guides/versioning.md): el controlador y los DTO que declaran rutas reciben `#[ApiVersion]`.

```bash
php bin/console ostrel:make:crud Book --api-version=2
```

### `--style=dto`

Declara las rutas en los DTO de entrada, con un handler por ruta (consulta [Rutas en los DTO](../guides/dto-routes.md)):

```bash
php bin/console ostrel:make:crud Book --style=dto --path=/books
```

```
src/Controller/BookController.php          Read and delete, which have no input DTO
src/Dto/Book/CreateBook.php                #[Post] route
src/Dto/Book/ReplaceBook.php               #[Put] route
src/Dto/Book/UpdateBook.php                #[Patch] route
src/Dto/Book/BookView.php
src/Filter/BookFilter.php                  #[GetList] route
src/Handler/Book/CreateBookHandler.php
src/Handler/Book/ListBookHandler.php
src/Handler/Book/ReplaceBookHandler.php
src/Handler/Book/UpdateBookHandler.php
```

## `ostrel:make:dto`

```bash
php bin/console ostrel:make:dto Book\\CreateBook --from=Book
php bin/console ostrel:make:dto Book\\UpdateBook --type=partial --from=Book
php bin/console ostrel:make:dto Book\\BookView --type=output --from=Book
```

| Opción | Significado |
|---|---|
| `--type` | `input`, el valor por defecto, con las restricciones que implican sus tipos; `partial`, el payload de una [petición `PATCH`](../guides/partial-updates.md); `output`, devuelto a los clientes |
| `--from` | Clase cuyas propiedades se copian, como una entidad. Se acepta el nombre corto de una entidad. Sin esta opción, los campos se preguntan uno por uno |

Se admiten escalares, arrays, fechas, enums respaldados y UID de Symfony. Las demás propiedades se omiten y se listan.

## `ostrel:make:filter`

```bash
php bin/console ostrel:make:filter Book --from=Book
```

Escribe `src/Filter/BookFilter.php`. Todas las propiedades son opcionales, y se rechazan los nombres reservados por la paginación y la ordenación.

## `ostrel:make:handler`

Escribe el handler de un DTO de entrada o de un filtro existente, y declara su ruta en el DTO:

```bash
php bin/console ostrel:make:handler Book\\PublishBook --method=post --path=/books/{id}/publish
```

```php
#[Post('/books/{id}/publish', handler: PublishBookHandler::class, status: 201)]
final readonly class PublishBook
{
    // ...
}

final readonly class PublishBookHandler
{
    public function __invoke(string $id, #[MapRequestPayload] PublishBook $input): void
    {
        // TODO: use the input, and return an output DTO
    }
}
```

La ruta se deduce del nombre del DTO, y se cambia con las opciones:

| DTO | Ruta | Handler |
|---|---|---|
| `Book\ReplaceBook` | `#[Put('/book/{id}')]` | `Book\ReplaceBookHandler` |
| `Book\UpdateBook` | `#[Patch('/book/{id}')]` | `Book\UpdateBookHandler` |
| `BookFilter` | `#[GetList('/book')]` | `Book\ListBookHandler` |
| Los demás, como `Book\CreateBook` | `#[Post('/book', status: 201)]` | `Book\CreateBookHandler` |

| Opción | Significado |
|---|---|
| `--method` | `post`, `put`, `patch` o `get-list` |
| `--path` | Path de la ruta |
| `--name` | Nombre del handler |

Solo se añaden al DTO el atributo y sus imports: el resto del archivo conserva su formato.

## `ostrel:make:controller`

```bash
php bin/console ostrel:make:controller Author
php bin/console ostrel:make:controller Author --invokable
```

Escribe un controlador con una ruta `#[Get]` que devuelve un array de ejemplo, que hay que reemplazar por un DTO de salida. `--invokable` escribe un único método `__invoke()`.

## Después de generar

El código pertenece a tu aplicación: modifícalo libremente. No sigue las versiones posteriores de Ostrel: el [changelog][changelog] lista los cambios del código generado, para aplicarlos a mano cuando quieras.

El diseño se describe en el [ADR 0017](../../adr/0017-maker.md).

[maker-bundle]: https://symfony.com/bundles/SymfonyMakerBundle/current/index.html
[changelog]: https://github.com/Ostrel-php/ostrel/blob/main/CHANGELOG.md
