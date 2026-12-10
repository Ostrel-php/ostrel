---
title: Partial updates
description: Write PATCH routes that tell an absent field from a field set to null.
---

A `PATCH` request only holds the fields to change. The application must tell an absent field, which keeps its value, from a field set to `null`, which clears it. Ostrel adds no type for this: a plain PHP class does it, with the Symfony Serializer, Validator and ObjectMapper.

## The payload

The payload of a `#[Patch]` route is a mutable class whose properties have a type and **no default value**:

```php
namespace App\Dto\Book;

use Symfony\Component\Validator\Constraints as Assert;

final class UpdateBook
{
    #[Assert\NotBlank(allowNull: true)]
    public string $title;

    #[Assert\Length(max: 200)]
    public ?string $subtitle;
}
```

A property absent from the payload stays uninitialized. ObjectMapper skips uninitialized properties, so the entity only receives the fields sent by the client:

```php
use Ostrel\Attribute\Patch;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\ObjectMapper\ObjectMapperInterface;

#[Patch('/books/{id:book}')]
public function update(Book $book, #[MapRequestPayload] UpdateBook $input): BookView
{
    $this->objectMapper->map($input, $book);
    $this->entityManager->flush();

    return BookView::from($book);
}
```

| Payload | `title` | `subtitle` |
|---|---|---|
| `{}` | unchanged | unchanged |
| `{"subtitle": "Part one"}` | unchanged | changed |
| `{"subtitle": null}` | unchanged | cleared |
| `{"title": null}` | `422` | unchanged |
| `{"title": ""}` | `422` | unchanged |

The type of the property decides whether `null` is accepted: `string` rejects it, `?string` clears the value.

## `NotBlank(allowNull: true)`

The Validator reads an absent property as `null`. A plain `NotBlank` rejects `null`, so it would make the field mandatory in every request. `allowNull: true` lets the absent field through, and still rejects the empty string:

| Declaration | Absent | `null` | `""` |
|---|---|---|---|
| `#[NotBlank] public string $title;` | `422`, so rejected when the container is compiled | `422` | `422` |
| `#[NotBlank(allowNull: true)] public string $title;` | unchanged | `422` | `422` |
| `#[NotBlank(allowNull: true)] public ?string $title;` | unchanged | cleared | `422` |

`NotNull` is not needed: a type that is not nullable already rejects `null`.

## Checked at compile time

These mistakes would be silent, so Ostrel checks the payload of every `#[Patch]` route when the container is compiled. It rejects:

- a `readonly` property not set by the constructor: the Serializer would never write it, and the payload would be lost without an error;
- `NotBlank` without `allowNull: true`, or `NotNull`, on a property without a default value: an absent field would be refused.

```
The constraint "Symfony\Component\Validator\Constraints\NotBlank" of "App\Dto\Book\UpdateBook::$title",
mapped by the #[Patch] route of "App\Controller\BookController::update()", rejects the requests that do not
hold this field. Use "NotBlank(allowNull: true)": a type that is not nullable already rejects null.
```

The check covers the controllers registered as services and the handlers of [routes on DTOs](dto-routes.md). A payload initialized by its constructor stays allowed, when the application does not need the difference.

## Reading the payload yourself

Reading an uninitialized property throws an `Error`. Without ObjectMapper, check it first:

```php
$class = new \ReflectionClass($input);
if ($class->getProperty('subtitle')->isInitialized($input)) {
    $book->setSubtitle($input->subtitle);
}
```

## OpenAPI

In the [OpenAPI document](openapi.md), the payload of a `#[Patch]` operation has no required property. A class also used by another operation gets a second schema, suffixed with `-Partial`, when the required properties differ.

## Limits

- Only the top-level fields are partial: a nested object is replaced as a whole, unlike [JSON Merge Patch][rfc7396].
- [JSON Patch][rfc6902], a list of operations, is not supported.
- XML has no `null`: a client sending XML cannot clear a field.

The design is described in [ADR 0018](../adr/0018-partial-updates.md).

[rfc7396]: https://www.rfc-editor.org/rfc/rfc7396
[rfc6902]: https://www.rfc-editor.org/rfc/rfc6902
