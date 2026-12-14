---
title: Responses and formats
description: How Ostrel turns the value returned by a controller into a response.
---

On an Ostrel route, the controller returns a value and Ostrel serializes it, in the format asked by the client. This page describes the rules. They apply to the routes declared with an Ostrel attribute, on a controller or on a DTO; a route declared with the Symfony `#[Route]` attribute alone is not changed.

## Status code

The status code is chosen in this order:

1. the `status` argument of the route attribute, such as `#[Post('/books', status: 201)]`;
2. the `code` of a Symfony `#[Serialize]` attribute on the controller, `200` when not given;
3. `204 No Content` when the controller returns `null` or is `void`;
4. `200 OK`.

A `null` result always gives an empty body. A `Response` returned by the controller is sent unchanged, with its own status.

## Formats

The format is negotiated from the `Accept` header, among the formats enabled under `ostrel.view.formats`:

| Format | Media type |
|---|---|
| `json` | `application/json` |
| `xml` | `application/xml` |

```bash
curl -H 'Accept: application/xml' https://api.example.com/books/1
```

```xml
<?xml version="1.0"?>
<response><id>1</id><title>Dune</title><author>Frank Herbert</author></response>
```

- Without an `Accept` header, the response is in JSON.
- When the client accepts several formats with the same quality, the order of `ostrel.view.formats` decides.
- The response carries the media type asked by the client, such as `text/xml`, or the standard one when the client sent a wildcard.
- When no enabled format is acceptable, the response is a `406 Not Acceptable` problem. It is sent before the controller runs, so nothing is changed. Credentials checked by the firewall, such as `access_control`, come first: a client without them gets a `401`. `#[IsGranted]` is checked later, with the controller, so after the `406`.
- A format fixed by the route, with the `format` argument, takes precedence.
- Negotiated responses carry a `Vary: Accept` header.
- A controller declaring nothing to serialize, with a `Response`, `void`, `never` or `null` return type, is not negotiated: a `DELETE` answering `204` accepts any `Accept` header.

A route sending another format, such as a CSV export, returns a `Response` and fixes its format, which also gives the format of its errors:

```php
#[Get('/books/export', format: 'csv')]
public function export(): Response
{
    return new Response($csv, 200, ['Content-Type' => 'text/csv']);
}
```

Browsers send `application/xml` with a higher quality than `*/*`: a page opened in a browser gets XML. To serve JSON only:

```yaml
# config/packages/ostrel.yaml
ostrel:
    view:
        formats: [json]
```

JSON is written without escaping slashes and Unicode characters: `/books` and `é` stay as they are, instead of `\/books` and `\u00e9`.

Request payloads are decoded by `#[MapRequestPayload]` according to their `Content-Type`, in JSON or XML.

The format does not take part in routing: two routes on the same path, such as an HTML page and an API route, cannot be told apart by the `Accept` header. The first one declared answers. Serve the API under its own path, such as `/api` or a [version prefix](versioning.md).

## Output DTOs

An entity is never serialized directly: the response holds what an output DTO[^dto] declares, and nothing else. There are two ways to build it.

Build it in the controller:

```php
#[Get('/books/{id}')]
public function show(Book $book): BookView
{
    return BookView::from($book);
}
```

Or return the entity, and declare the DTO with the `map` option of `#[Serialize]`. Symfony [ObjectMapper][object-mapper] then copies the properties of the same name:

```php
use Symfony\Component\HttpKernel\Attribute\Serialize;

#[Get('/books/{id}')]
#[Serialize(map: BookView::class)]
public function show(Book $book): Book
{
    return $book;
}
```

On a [collection](collections.md), `map` applies to each item.

### The entity guard

Serializing a Doctrine entity on an Ostrel route always fails, in every environment:

```
The Doctrine entity "App\Entity\Book" cannot be serialized by an Ostrel route. Return an output DTO, or declare one with #[Serialize(map: ...)].
```

The guard also finds an entity nested in a DTO. It only applies to the responses of Ostrel routes: the other uses of the Serializer in your application are not affected. Streamed responses (`stream: true`) are not checked.

## `#[Serialize]` options

The Symfony `#[Serialize]` attribute stays available on the controller of an Ostrel route, for what Ostrel does not set:

```php
#[Get('/books/{id}')]
#[Serialize(headers: ['Cache-Control' => 'max-age=60'], context: ['groups' => ['public']])]
public function show(Book $book): BookView
```

Ostrel reads it and keeps its `headers`, `context`, `map` and `stream` options. A `json_encode_options` given in the `context` replaces the JSON options of Ostrel.

## Without the view layer

`ostrel.view.enabled: false` turns these rules off: controllers then return their own `Response`. The `status` argument and `#[GetList]` need the view layer, so using them is an error when the container is compiled. See [Configuration](../configuration.md).

The design is described in [ADR 0009](../adr/0009-view-layer.md).

[^dto]: Data Transfer Object: a plain object carrying data between HTTP and the application.

[object-mapper]: https://symfony.com/doc/current/object_mapper.html
