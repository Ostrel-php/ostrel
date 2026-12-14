# ADR 0014: OpenAPI generation

- **Status:** Accepted
- **Date:** 2026-12-09
- **Amended:** 2026-12-11 (uploaded files, exceptions whose status cannot be known, one document per API version)
- **Amended:** 2026-12-14 (served by a route, hidden operations, routes sharing a path and a method, after an external review)

## Context

Ostrel promises an [OpenAPI][openapi] description of the API generated from the code. Everything it needs is already declared once:

- routes, methods and statuses ([ADR 0005](0005-routing-attributes.md), [ADR 0008](0008-dto-routes.md), [ADR 0009](0009-view-layer.md));
- request payloads (`#[MapRequestPayload]`), output DTOs (`map:`) and enabled formats ([ADR 0009](0009-view-layer.md));
- problems ([ADR 0010](0010-error-handling.md));
- collections, pagination, sortable fields and filter DTOs ([ADR 0011](0011-collections-and-pagination.md), [ADR 0013](0013-filtering-and-sorting.md)).

Symfony 8.2 has no OpenAPI component. [NelmioApiDocBundle][nelmio] supports Symfony 8, but describes operations through the attributes of `zircote/swagger-php`: the developer would declare a second time what Ostrel already knows.

## Decision

### Generator

Ostrel generates the document itself, as a plain PHP array, without an OpenAPI library. Types are read with `symfony/type-info`; generic types only written in PHPDoc (`Page<BookView>`, `list<string>`) are read with `phpstan/phpdoc-parser`, which also provides the descriptions. Both packages are declared in `require`, with `symfony/console` for the dump command.

The document declares **OpenAPI 3.1** (`3.1.2`), whose schemas are JSON Schema 2020-12. OpenAPI 3.2 is not targeted yet: its support by tools is still incomplete.

### Exposure

- The document is built at cache warmup and stored in the cache directory: requests never build it. In debug mode, it is rebuilt when a route or a described class changes.
- `ostrel:openapi:dump` writes it to the standard output or a file, for CI, exports and client generation. It writes JSON, or YAML when `symfony/yaml` is installed: an optional integration, constrained by `conflict` like Monolog.
- It is served when `ostrel.openapi.path` is set (for example `/openapi.json`), by a route of the `ostrel.dto_routes` resource, which every Ostrel application imports. It is disabled by default, so that the surface of the API is not published by accident. Being a route, it is protected by Symfony Security like any other (`access_control`); the listener running before the router, first chosen, escaped the firewall.
- The `info` object (title, version, description) is configured under `ostrel.openapi.info`.
- No documentation UI is bundled; any OpenAPI viewer can read the document.

### Scope

Only Ostrel routes are described: a plain Symfony route does not carry enough metadata to be described correctly. A processor (see below) can add it.

### What is inferred

- **Operations:** path, method and path parameters; `requirements` become `pattern`.
- **Request body:** the DTO of the `#[MapRequestPayload]` parameter, or the DTO declaring the route. Without them, the files of the `#[MapUploadedFile]` parameters, as a `multipart/form-data` object: a file is `type: string` with `contentMediaType: application/octet-stream`, a list of files an array of them, and the `mimeTypes` of a `File` constraint give the `contentType` of the encoding. Their `validationFailedStatusCode` (`422` by default) is listed with the problems.
- **Response:** the status given by `status` or by the rules of [ADR 0009](0009-view-layer.md); the schema of the returned type, or of the target of `map:`; `204` without content for `null`.
- **Collections:** the `items`, `pagination` and `links` envelope, without `pagination` and `links` for `pagination: false`; the `page` and `itemsPerPage` query parameters with their configured names and limits; the `sort` parameter with an `enum` of the accepted fields (`title`, `-title`, ...) and its default; the properties of the `#[MapFilter]` or `#[MapQueryString]` DTO as query parameters, nested properties using the bracket notation (`price[gte]`).
- **Media types:** every enabled format (`application/json`, `application/xml`) shares the same schema.
- **Problems:** a shared `Problem` schema, served as `application/problem+json` and `application/problem+xml`. Every operation lists the problems it can produce: `400` for invalid filters, sorts and pagination, `406` when the format is negotiated, `400` (malformed body), `415` (unsupported format) and the `validationFailedStatusCode` of `#[MapRequestPayload]` (`422` by default), the `validationFailedStatusCode` of `#[MapFilter]` and `#[MapQueryString]`, and the exceptions declared with `#[ApiDoc]`. The status of a declared exception comes from `framework.exceptions`, then `#[Problem]`, then the exception itself when it is an HTTP exception built without arguments, `500` when it is not an HTTP exception. The HTTP exceptions of Symfony built with arguments have a known status: `401` for `UnauthorizedHttpException`, `405` for `MethodNotAllowedHttpException`, `409` for `ConcurrentRequestHttpException`. Another HTTP exception whose status cannot be known this way fails the build of the document with a message asking for `#[Problem(status: ...)]`: it would be described as a `500`. A problem type with a `type`, a `title` or extension members gets its own schema extending `Problem`; several problems sharing a status are combined with `anyOf`.

### Validation constraints

The Symfony constraints of a DTO are translated into JSON Schema keywords, for the validation groups of the mapping attribute when they are static, `Default` otherwise:

| Constraints | JSON Schema |
|---|---|
| `NotBlank` | `minLength: 1` on strings, `minItems: 1` on arrays; the property is required, unless `allowNull` is set |
| `NotNull` | the property is required and not nullable |
| `Length`, `Count` | `minLength`, `maxLength`, `minItems`, `maxItems`; `Length` only when counting code points, without `maxLength` when a normalizer is set |
| `Range`, `GreaterThan`, `GreaterThanOrEqual`, `LessThan`, `LessThanOrEqual` | `minimum`, `exclusiveMinimum`, `maximum`, `exclusiveMaximum` |
| `Positive`, `PositiveOrZero`, `Negative`, `NegativeOrZero` | `exclusiveMinimum: 0`, `minimum: 0`, `exclusiveMaximum: 0`, `maximum: 0` |
| `DivisibleBy` | `multipleOf` |
| `Choice` (strict, with `choices`) | `enum`, or `items.enum` with `minItems` and `maxItems` when `multiple`; `not: {enum}` when `match` is `false` |
| `Unique` | `uniqueItems: true` |
| `Regex` | `pattern` from its HTML pattern, anchored, which also covers `match: false`; ignored when the pattern has modifiers |
| `Email`, `Url`, `Uuid`, `Hostname`, `Date` | `format: email`, `uri` (without `relativeProtocol`), `uuid` (when `strict`), `hostname`, `date` |
| `DateTime` | `format: date-time`, only with the RFC 3339 format: the default `Y-m-d H:i:s` is not a JSON Schema date-time |
| `Ip` | `format: ipv4` or `ipv6`, `anyOf` both for `all` |
| `Valid` | the nested DTO is described |

Constraints without a JSON Schema equivalent (`Callback`, `Expression`, `Time`, `Ulid`, custom constraints) are ignored: the document may be less strict than the validation, never stricter. Constraint values given as property paths, callbacks or non-numeric bounds are ignored too. `All` applies its constraints to the items of an array.

### Descriptions and adjustments

- The summary and description of an operation come from the PHPDoc of the controller method, or of the DTO declaring the route; those of a property come from its PHPDoc. Path parameters are described by the `@param` tags of the method.
- The tag of an operation is the short name of its controller, or of the DTO declaring the route, without a `Controller` suffix.
- `#[ApiDoc]` completes what cannot be inferred, on a controller method, a controller class or a DTO:

  ```php
  #[ApiDoc(summary: 'Order a book', tags: ['Orders'], deprecated: true, problems: [OutOfStockException::class])]
  ```

- With API versions ([ADR 0023](0023-api-versioning.md)), a document is built per version.
- `#[ApiDoc(hidden: true)]` leaves an operation out of the document, such as an internal route.
- The document describes one operation per path and method. Two routes sharing both, differing by their host or condition only, stop the build of the document with a message, rather than one replacing the other silently.
- Services implementing `OpenApiProcessorInterface`, autoconfigured, receive the final document and may change it (`securitySchemes`, `servers`, examples, extra routes), in the order of their tag priority. Empty JSON objects are `\stdClass` instances in the document they receive.

## Consequences

- An Ostrel API is documented without any OpenAPI-specific declaration; `#[ApiDoc]` is only needed for what code cannot express.
- Filters, sorts, pagination and problems are described exactly as they are validated.
- The document can be checked in CI with `ostrel:openapi:dump`, and diffed between releases.
- Ostrel depends on `phpstan/phpdoc-parser` at runtime.
- The constraint translation must follow new Symfony constraints; unknown ones are ignored, never guessed.

[openapi]: https://spec.openapis.org/oas/v3.1.2.html
[nelmio]: https://github.com/nelmio/NelmioApiDocBundle
