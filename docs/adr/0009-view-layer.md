# ADR 0009: View layer

- **Status:** Accepted
- **Date:** 2026-12-09
- **Amended:** 2026-12-14 (no negotiation without a value to serialize, negotiation after the firewall, after an external review)

## Context

Ostrel controllers and DTO handlers ([ADR 0008](0008-dto-routes.md)) return objects, which must be turned into HTTP responses.

Symfony 8.2 already provides the [`#[Serialize]`][symfony-serialize] attribute: placed on a controller, it serializes the returned value in the request format (`json` by default), with options for the status code, headers, serialization context, mapping through the [ObjectMapper][symfony-object-mapper] (`map`) and JSON streaming (`stream`). It does not read the `Accept` header, and it only runs when the attribute is present.

## Decision

Ostrel builds on `#[Serialize]` and only adds what is missing.

### Implicit serialization

Every route declared with an Ostrel HTTP method attribute, on a controller or on a DTO, serializes the value returned by its controller or handler as if `#[Serialize]` were present. Routes declared with the Symfony `#[Route]` attribute only keep the Symfony behavior.

A `#[Serialize]` attribute on the controller or handler stays possible to set headers, the serialization context, `map` or `stream`. Ostrel reads it and passes its options to the Symfony listener.

A returned `Response` is sent unchanged.

### Status code

The HTTP method attributes accept a `status` argument, so that the status code is declared with the route, including on DTOs:

```php
#[Post('/books', status: 201, handler: CreateBookHandler::class)]
final readonly class CreateBook { /* ... */ }
```

The status code is chosen in this order:

1. `status` of the route attribute;
2. `code` of an explicit `#[Serialize]`;
3. `204 No Content` with an empty body when the returned value is `null`;
4. `200 OK`.

The `#[ResponseStatus]` attribute planned in the architecture document is dropped: `status` and `#[Serialize(code: ...)]` cover it.

### Content negotiation

- On Ostrel routes, the response format is negotiated from the `Accept` header among the enabled formats. Each format gets the quality of the most specific range matching its canonical media type (`application/json`, `application/xml` as recommended by [RFC 7303][rfc7303]); aliases such as `text/xml` only count when requested explicitly. The highest quality wins, ties go to the configuration order, and an absent header selects JSON.
- The response carries the media type requested by the client, or the canonical one when it was matched through a wildcard.
- When no enabled format is acceptable, the request fails with `406 Not Acceptable` before the controller runs, so that no side effect happens. The negotiation runs after the firewall of Symfony Security: a client without credentials gets a `401` from `access_control` first. `#[IsGranted]` is evaluated with the controller, after the negotiation.
- A format fixed by the route (`format` argument, `_format` default) takes precedence over negotiation. It is the way to serve another format, such as a CSV export returning a `Response`.
- A controller whose return type holds nothing to serialize, `Response`, `void`, `never` or `null`, is not negotiated: a `204` or a `Response` built by the controller does not depend on the `Accept` header. The return type is read from the code, before the controller runs.
- The format does not take part in routing: two routes on the same path, an HTML page and an API route, cannot be told apart by `Accept`. Serving HTML and an API on the same path is out of scope.
- Browsers send `application/xml;q=0.9` and `*/*;q=0.8`: with XML enabled, they get XML. This follows RFC 9110; an API serving JSON only sets `ostrel.view.formats: [json]`.
- Negotiated responses carry `Vary: Accept`.
- Enabled formats are configured under `ostrel.view.formats`. This step implements `json` and `xml` (Symfony `JsonEncoder` and `XmlEncoder`). JSON-LD (`application/ld+json`) is not supported ([ADR 0012](0012-json-ld.md)).
- JSON is written with `JSON_UNESCAPED_SLASHES` and `JSON_UNESCAPED_UNICODE`, keeping the Symfony default `JSON_PRESERVE_ZERO_FRACTION`: responses are read by API clients and developers, never embedded in HTML, so `/numbers` and `é` stay as they are instead of `\/numbers` and `\u00e9`. This also applies to problems ([ADR 0010](0010-error-handling.md)). A `json_encode_options` given in the context of an explicit `#[Serialize]` takes precedence.
- Request payloads are decoded by `#[MapRequestPayload]` according to their `Content-Type`, which already supports JSON and XML.

### Mapping entities to output DTOs

[ADR 0002](0002-dto-first.md) requires output DTOs. They can be built explicitly (`BookView::from($book)`) or declared with the `map` option of `#[Serialize]`, which lets the controller return the entity:

```php
#[Get('/books/{id}')]
#[Serialize(map: BookView::class)]
public function show(Book $book): Book
{
    return $book;
}
```

`map` relies on `symfony/object-mapper`, which Ostrel requires since [ADR 0011](0011-collections-and-pagination.md) applies `map` to the items of collections itself.

### Entity guard

Serializing a Doctrine entity on an Ostrel route always fails, in every environment, with an error explaining how to return an output DTO or use `map`.

- The guard is a normalizer registered before the others. It only acts on values serialized by the Ostrel view layer (flag in the serialization context), so other uses of the serializer in the application are not affected. Its support depends on the context, so the serializer cannot cache it: it is asked for every object normalized in the application. It reads the context first, which keeps this cost low.
- Since it runs during normalization, it applies after `map` and also catches entities nested in a DTO.
- An entity is a class, or a parent class for Doctrine proxies, carrying the `Doctrine\ORM\Mapping\Entity` attribute. With DoctrineBundle, the Doctrine metadata are used too, and cover entities mapped in XML or PHP ([ADR 0019](0019-doctrine-bridge.md)).
- Streamed responses (`stream: true`) bypass normalizers and are not guarded.

### Integration

- The Ostrel HTTP method attributes mark their routes with an `_ostrel_status` default, holding the `status` argument.
- A `kernel.request` listener, after the router and the firewall, negotiates the format of Ostrel routes.
- A `kernel.view` listener, with a priority above the Symfony controller attributes listener, builds a `Serialize` instance from the route status and the explicit attribute, adds the guard flag to the context and delegates to the Symfony `SerializeControllerResultAttributeListener`. Setting the response stops the propagation, so the Symfony listener does not serialize a second time.

## Consequences

- Controllers and handlers of Ostrel routes return plain objects, with no response building code.
- Ostrel depends on the `SerializeControllerResultAttributeListener` service and on the `ControllerAttributeEvent` class; tests must lock this integration.
- The guard turns an accidental entity exposure into an immediate error.
- When the controller return type differs from the response body (`map`), the OpenAPI generator must read the `map` option to describe the response.

[symfony-serialize]: https://github.com/symfony/symfony/blob/8.2/src/Symfony/Component/HttpKernel/Attribute/Serialize.php
[symfony-object-mapper]: https://symfony.com/doc/current/object_mapper.html
[rfc7303]: https://www.rfc-editor.org/rfc/rfc7303
