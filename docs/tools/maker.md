---
title: Maker commands
description: Generate controllers, DTOs, filters, handlers and whole CRUD APIs.
---

Ostrel generates plain PHP that belongs to your application: no base class, nothing generated at runtime. The commands are built on [MakerBundle][maker-bundle], and only exist when it is installed:

```bash
composer require --dev symfony/maker-bundle
```

| Command | Generates |
|---|---|
| `ostrel:make:crud` | Every class exposing a Doctrine entity |
| `ostrel:make:controller` | A controller with an Ostrel route |
| `ostrel:make:dto` | An input, partial or output DTO |
| `ostrel:make:filter` | The filter DTO of a collection |
| `ostrel:make:handler` | A handler, and its route on an input DTO |

Run a command without arguments to answer its questions one by one. An existing file is never overwritten.

## `ostrel:make:crud`

Exposes a Doctrine entity through six operations:

```bash
php bin/console ostrel:make:crud Book --path=/books
```

| Operation | Route | Success |
|---|---|---|
| List, filtered, sorted and paginated | `#[GetList('')]` | `200` |
| Read | `#[Get('/{id:book<\d+>}')]` | `200` |
| Create | `#[Post('', status: 201)]` | `201` |
| Replace | `#[Put('/{id:book<\d+>}')]` | `200` |
| Partial update | `#[Patch('/{id:book<\d+>}')]` | `200` |
| Delete | `#[Delete('/{id:book<\d+>}')]` | `204` |

The files:

```
src/Controller/BookController.php
src/Dto/Book/CreateBook.php
src/Dto/Book/ReplaceBook.php
src/Dto/Book/UpdateBook.php
src/Dto/Book/BookView.php
src/Filter/BookFilter.php
```

The controller uses Doctrine and the [Doctrine bridge](../doctrine/lists.md): the entity is loaded from the path, ObjectMapper copies the values between the entity and the DTOs, and the list goes through `QueryFilter` and `QueryPaginator`. Here is its list:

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

- The fields come from the entity. The identifier is only in the output DTO, and the Doctrine column decides whether a field is required; its length gives a `Length` constraint.
- The `UpdateBook` payload follows the rules of [partial updates](../guides/partial-updates.md).
- The list filters on equality, and sorts on every column except JSON ones. Change the operators with `#[FilterBy]`.
- Associations are not generated yet: the command lists the properties it skipped.
- Entities with a composite identifier, or identified by an association, are refused.

:::caution
The DTOs hold every property of the entity. Remove those that clients must not read or write, and protect the routes: no access control is generated.
:::

### `--pagination=cursor`

Paginates the list by cursor instead of page number (see [Cursor pagination](../guides/collections.md#cursor-pagination)):

```bash
php bin/console ostrel:make:crud Book --pagination=cursor
```

The list then receives a `CursorPagination`, returns a `CursorPage` and calls `paginateByCursor()`. Nullable fields are not sortable: rows where a sorted field is `NULL` would be skipped.

### `--api-version`

Serves the routes in a [version of the API](../guides/versioning.md): the controller and the DTOs declaring routes get `#[ApiVersion]`.

```bash
php bin/console ostrel:make:crud Book --api-version=2
```

### `--style=dto`

Declares the routes on the input DTOs, with a handler per route (see [Routes on DTOs](../guides/dto-routes.md)):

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

| Option | Meaning |
|---|---|
| `--type` | `input`, the default, with the constraints its types imply; `partial`, the payload of a [`PATCH` request](../guides/partial-updates.md); `output`, returned to clients |
| `--from` | Class whose properties are copied, such as an entity. The short name of an entity is accepted. Without it, the fields are asked one by one |

Scalars, arrays, dates, backed enums and Symfony UIDs are supported. The other properties are skipped and listed.

## `ostrel:make:filter`

```bash
php bin/console ostrel:make:filter Book --from=Book
```

Writes `src/Filter/BookFilter.php`. Every property is optional, and the names reserved by pagination and sorting are refused.

## `ostrel:make:handler`

Writes the handler of an existing input DTO or filter, and declares its route on the DTO:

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

The route is guessed from the name of the DTO, and changed with the options:

| DTO | Route | Handler |
|---|---|---|
| `Book\ReplaceBook` | `#[Put('/book/{id}')]` | `Book\ReplaceBookHandler` |
| `Book\UpdateBook` | `#[Patch('/book/{id}')]` | `Book\UpdateBookHandler` |
| `BookFilter` | `#[GetList('/book')]` | `Book\ListBookHandler` |
| Others, such as `Book\CreateBook` | `#[Post('/book', status: 201)]` | `Book\CreateBookHandler` |

| Option | Meaning |
|---|---|
| `--method` | `post`, `put`, `patch` or `get-list` |
| `--path` | Path of the route |
| `--name` | Name of the handler |

Only the attribute and its imports are added to the DTO: the rest of the file keeps its formatting.

## `ostrel:make:controller`

```bash
php bin/console ostrel:make:controller Author
php bin/console ostrel:make:controller Author --invokable
```

Writes a controller with a `#[Get]` route returning a sample array, to replace with an output DTO. `--invokable` writes a single `__invoke()` method.

## After generating

The code belongs to your application: change it freely. It does not follow later versions of Ostrel: the [changelog][changelog] lists the changes of the generated code, to apply by hand when you want them.

The design is described in [ADR 0017](../adr/0017-maker.md).

[maker-bundle]: https://symfony.com/bundles/SymfonyMakerBundle/current/index.html
[changelog]: https://github.com/Ostrel-php/ostrel/blob/main/CHANGELOG.md
