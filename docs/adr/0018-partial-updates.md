# ADR 0018: Partial updates

- **Status:** Accepted
- **Date:** 2026-12-10

## Context

A `PATCH` request only holds the fields to change. The application must tell an absent field (keep the value) from a field set to `null` (clear the value). A DTO with constructor defaults loses this difference: both give `null`.

PHP has a native state for it: a typed property without a default value is uninitialized until it is written. Measured on Symfony 8.2 with such a DTO:

- the Serializer leaves the properties absent from the payload uninitialized, and rejects `null` for a type that is not nullable;
- the Validator reads an uninitialized property as `null`, which most constraints accept, but not `NotBlank` nor `NotNull`;
- ObjectMapper skips uninitialized properties when it maps the DTO to an existing object;
- on a `readonly` DTO without a constructor, the Serializer writes nothing, without any error: the whole payload is silently lost.

## Decision

### Payload

The payload of a `#[Patch]` route is a mutable DTO whose properties have a type and no default value:

```php
final class UpdateBook
{
    #[Assert\NotBlank(allowNull: true)]
    public string $title;

    #[Assert\Length(max: 200)]
    public ?string $subtitle;
}

#[Patch('/books/{id}')]
public function update(Book $book, #[MapRequestPayload] UpdateBook $input): BookView
{
    $this->objectMapper->map($input, $book);
    // ...
}
```

| Payload | `title` | `subtitle` |
|---|---|---|
| `{}` | unchanged | unchanged |
| `{"subtitle": null}` | unchanged | cleared |
| `{"title": null}` | `422` | unchanged |
| `{"title": ""}` | `422` | unchanged |

Ostrel adds no type and no mapping: the Symfony components already behave as needed.

#### `NotBlank(allowNull: true)`

The Validator reads an absent field as `null`. A plain `NotBlank` rejects `null`, so it would make the field mandatory in every `PATCH` request. `allowNull: true` lets the absent field through, and the empty string is still rejected.

It does not let the client send `null`: the type of the property decides. With `string`, the Serializer rejects `{"title": null}` before the validation. With `?string`, `null` is accepted and clears the value.

| Declaration | Absent | `null` | `""` |
|---|---|---|---|
| `#[NotBlank] public string $title;` | `422` (rejected at compile time) | `422` | `422` |
| `#[NotBlank(allowNull: true)] public string $title;` | unchanged | `422` | `422` |
| `#[NotBlank(allowNull: true)] public ?string $title;` | unchanged | cleared | `422` |

`NotNull` has no such option and is not needed: a type that is not nullable already rejects `null`.

### Compile-time check

The mistakes above are silent, so a compiler pass checks the `#[MapRequestPayload]` DTO of every `#[Patch]` route, for controllers registered as services and for handlers. It rejects:

- a `readonly` property that is not set by the constructor: it would never be written;
- `NotBlank` without `allowNull: true`, or `NotNull`, on a property without a default value: an absent field would be refused.

A DTO initialized by its constructor stays allowed: the application may not need the difference.

### OpenAPI

The payload schema of a `#[Patch]` operation has no required property, except the constructor parameters without a default value ([ADR 0014](0014-openapi.md)). A DTO also used as a whole by another operation gets a separate schema, suffixed with `-Partial`, when the required properties differ. `NotBlank(allowNull: true)` gives `minLength: 1` without making the property required, on every operation.

### Limits

- Only top-level fields are partial. A nested object is handled as a whole, unlike in [JSON Merge Patch][rfc7396]. Symfony accepts `application/merge-patch+json` as JSON, but the OpenAPI document only announces the enabled formats.
- [JSON Patch][rfc6902], a list of operations, is not supported.
- XML has no `null`: a client sending XML cannot clear a field.

## Consequences

- Partial updates work with plain PHP and Symfony, in hand-written and generated code.
- Reading an uninitialized property throws an error: code that does not use ObjectMapper must check it first.
- `PATCH` DTOs are the only ones that are not `readonly`.

[rfc7396]: https://www.rfc-editor.org/rfc/rfc7396
[rfc6902]: https://www.rfc-editor.org/rfc/rfc6902
