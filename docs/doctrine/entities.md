---
title: Entities in routes
description: Load the entity of a route from its path, and keep it out of the responses.
---

Ostrel works with any data source. With Doctrine ORM 3.7 or higher and DoctrineBundle 3, it adds a bridge: helpers for [lists](lists.md), and a few fixes to the way Symfony loads entities. The bridge is enabled as soon as DoctrineBundle is registered, with nothing to configure.

```bash
composer require symfony/orm-pack
```

## Loading the entity of a route

Symfony loads the entity typed on an argument from the path. `{id:book}` reads the `book` argument by its `id` field:

```php
use App\Entity\Book;
use Ostrel\Attribute\Get;
use Ostrel\Attribute\Patch;

#[Get('/books/{id:book<\d+>}')]
public function show(Book $book): BookView
{
    return $this->objectMapper->map($book, BookView::class);
}

#[Patch('/books/{id:book<\d+>}')]
public function update(Book $book, #[MapRequestPayload] UpdateBook $input): BookView
{
    $this->objectMapper->map($input, $book);
    $this->entityManager->flush();

    return $this->objectMapper->map($book, BookView::class);
}
```

- The signature says what is loaded: `Book $book` is one query, run before the method. Another field of the entity works the same way: `{slug:book}`.
- An unknown identifier gives a `404` problem, before the payload is validated.
- Nothing is saved implicitly: the method calls `flush()`.
- The same works on the handlers of [routes on DTOs](../guides/dto-routes.md).

For the other cases, such as several fields or a repository method with joins, use the Symfony [`#[MapEntity]`][map-entity] attribute. To run the query yourself, type the argument `int $id` instead.

### What the bridge adds

- **No `500` on a malformed value.** PostgreSQL refuses to compare some values with a column, such as a number too large for an integer column or a malformed UUID: Symfony then answers `500`. On Ostrel routes, these values give a `404` problem, like an unknown identifier. Only the database errors caused by the value are translated.
- **OpenAPI.** The path variables get the type of the matching property of the entity, and the operation describes its `404` response. See [OpenAPI](../guides/openapi.md).

## Entities stay out of responses

Serializing an entity on an Ostrel route always fails, in every environment:

```json
{
    "type": "about:blank",
    "title": "Internal Server Error",
    "status": 500,
    "detail": "The Doctrine entity \"App\\Entity\\Book\" cannot be serialized by an Ostrel route. Return an output DTO, or declare one with #[Serialize(map: ...)].",
    "instance": "urn:uuid:ea2f6d00-033f-42d7-bea4-408d18959eae"
}
```

The `detail` above is shown in debug mode; in production, clients only see `Internal Server Error`. Return an output DTO instead, built with ObjectMapper as above or with the `map` option of `#[Serialize]`: see [Responses and formats](../guides/responses.md#output-dtos).

With DoctrineBundle, the guard reads the Doctrine metadata: it covers entities mapped with attributes, XML or PHP, and the proxies of lazy entities.

## Generating the code

`ostrel:make:crud` writes a controller, the DTOs and the filter of an entity, using the mechanisms of this page and the [lists](lists.md) of the bridge. See [Maker commands](../tools/maker.md).

The design is described in [ADR 0019](../adr/0019-doctrine-bridge.md).

[map-entity]: https://symfony.com/doc/current/doctrine.html
