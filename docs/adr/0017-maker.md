# ADR 0017: Maker commands

- **Status:** Accepted
- **Date:** 2026-12-10

## Context

Ostrel prefers generated code that the developer owns to runtime generation ([ADR 0001](0001-positioning.md)). Being DTO-first ([ADR 0002](0002-dto-first.md)) and having one handler per route declared on a DTO ([ADR 0008](0008-dto-routes.md)) means more classes to write: the maker keeps this cheap.

[MakerBundle][maker-bundle] provides the infrastructure for such commands: interactive questions, class names, code templates, and file writing. It does not impose the `make:` prefix, and its own `make:controller` and `make:crud` target HTML applications.

## Decision

### Commands

The commands are built on MakerBundle and share the `ostrel:` prefix of every Ostrel command:

| Command | Generates |
|---|---|
| `ostrel:make:controller` | a controller with an Ostrel route |
| `ostrel:make:dto` | an input or output DTO |
| `ostrel:make:filter` | a filter DTO ([ADR 0013](0013-filtering-and-sorting.md)) |
| `ostrel:make:handler` | a handler, and the route on its input DTO |
| `ostrel:make:crud` | every class needed to expose a Doctrine entity |

MakerBundle is an optional integration: the commands only exist when the application registers it. It is a development dependency of Ostrel, constrained by `conflict`.

Existing files are never overwritten. The only file a command changes is the input DTO receiving the route of a new handler.

### Location

```
src/Controller/BookController.php
src/Dto/Book/CreateBook.php, ReplaceBook.php, UpdateBook.php, BookView.php
src/Filter/BookFilter.php
src/Handler/Book/CreateBookHandler.php, ...
```

Filters have their own directory: they describe a query, not a resource received or returned.

### Fields

- `--from=App\Entity\Book` reads the properties of an existing class and their types. The identifier of an entity is only kept in output DTOs. The short name of an entity is accepted. Scalars, arrays, dates, backed enums and Symfony UIDs are supported; other properties, and those the application cannot read or write, are skipped and listed.
- Otherwise, the fields are asked one by one: name, type, nullable.

On an entity, the Doctrine column decides whether a field is nullable, not the PHP type: entities often declare `?string $title = null` for a required column. Its length gives a `Length` constraint.

`ostrel:make:dto --type` selects an `input` DTO (the default), an `output` DTO, or the `partial` payload of a `PATCH` request ([ADR 0018](0018-partial-updates.md)).

Input DTOs get the constraints their types imply, such as `NotBlank` on a required string. Every property of a filter is optional, and the names reserved by pagination and sorting are refused.

### Handlers

`ostrel:make:handler` takes an existing input DTO or filter. The route is guessed from its name, and can be changed with `--method`, `--path` and `--name`:

| DTO | Route | Handler |
|---|---|---|
| `Book\ReplaceBook` | `#[Put('/book/{id}')]` | `Book\ReplaceBookHandler` |
| `Book\UpdateBook` | `#[Patch('/book/{id}')]` | `Book\UpdateBookHandler` |
| `BookFilter` | `#[GetList('/book')]` | `Book\ListBookHandler` |
| Others, such as `Book\CreateBook` | `#[Post('/book', status: 201)]` | `Book\CreateBookHandler` |

Only the attribute and the imports are added to the DTO: the rest of the file keeps its formatting.

### CRUD

`ostrel:make:crud` exposes a Doctrine entity through six operations:

| Operation | Attribute | Success |
|---|---|---|
| List, filtered, sorted and paginated | `#[GetList]` | `200` |
| Read | `#[Get]` | `200` |
| Create | `#[Post]` | `201` |
| Replace | `#[Put]` | `200` |
| Partial update ([ADR 0018](0018-partial-updates.md)) | `#[Patch]` | `200` |
| Delete | `#[Delete]` | `204` |

`--style` selects how the routes are declared:

- `controller`, the default: one controller with a method per operation;
- `dto`: routes declared on the input DTOs, with a handler per route. Read and delete have no input DTO: they stay on a controller.

The generated code uses Doctrine directly (`EntityManagerInterface`, `QueryBuilder`). It does not wait for the Doctrine bridge ([roadmap](../roadmap.md), Phase 4), and the developer changes it freely. Only this command requires Doctrine.

- The entity is loaded by Symfony from the path (`/{id:book<\d+>}`), and ObjectMapper copies the values between the entity and the DTOs.
- The list filters on equality, and sorts on every column except JSON ones. The identifier always ends the sort, so that pages do not overlap.
- Replacement and partial update share the properties that can be changed on an existing entity. Creation also has those only given to the constructor.
- The output DTO holds every readable property: the developer removes those that must not be exposed. No access control is generated.
- Nothing is written when one of the files exists.

### Tests

Each command runs in a temporary application. The generated code must pass PHPStan, and every operation of the generated CRUD, in both styles, is called against a real database.

## Consequences

- A working API is generated from an entity, as plain code without a base class.
- Generated code does not follow later versions of Ostrel: it belongs to the application.
- Associations between entities are not generated at first: the command lists the properties it skipped.
- Entities with a composite identifier, or identified by an association, are refused.
- With PostgreSQL, an integer identifier larger than its column gives a `500`: Symfony does not handle this Doctrine error when it loads the entity.

[maker-bundle]: https://symfony.com/bundles/SymfonyMakerBundle/current/index.html
