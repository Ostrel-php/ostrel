---
title: OpenAPI
description: The OpenAPI 3.1 document of your API, generated from the code.
---

Ostrel generates the [OpenAPI 3.1][openapi] document of your API from what the code already declares: routes, payloads, output DTOs, validation constraints, collections and problems. No OpenAPI attribute is needed.

## Getting the document

The document is built when the cache is warmed up, never during a request. In debug mode, it is rebuilt when a route or a described class changes.

Write it to the standard output or to a file, for CI, exports and client generation:

```bash
php bin/console ostrel:openapi:dump
php bin/console ostrel:openapi:dump --output=openapi.json
php bin/console ostrel:openapi:dump --format=yaml   # Needs symfony/yaml
```

Serve it over HTTP by setting its path:

```yaml
# config/packages/ostrel.yaml
ostrel:
    openapi:
        path: /openapi.json
        info:
            title: Library API
            version: 1.2.0
            description: Books and authors.
```

The path is not set by default, so that the surface of the API is not published by accident. The document is served in JSON, by a route of the `ostrel.dto_routes` resource that every Ostrel application imports. Symfony Security applies to it like to any route: protect it with `access_control`.

```yaml
# config/packages/security.yaml
security:
    access_control:
        - { path: ^/openapi\.json$, roles: ROLE_ADMIN }
```

No documentation interface is bundled: any OpenAPI viewer can read the document.

With [API versions](versioning.md), each version has its own document, served under the prefix of the version (`/v2/openapi.json`) and written with `--api-version=2`.

## What is described

Only the routes declared with an Ostrel attribute are described: a Symfony `#[Route]` does not tell enough about its responses. A processor can add others (see below).

| Source | Description |
|---|---|
| Route | Path, method and path parameters; the `requirements` of string parameters become a `pattern` |
| `#[MapRequestPayload]`, or the DTO declaring the route | Request body |
| `#[MapUploadedFile]` | A `multipart/form-data` request body, a binary property per file; the `mimeTypes` of a `File` constraint give its content type |
| Return type, or the target of `#[Serialize(map: ...)]` | Response body, with the status of the route |
| `#[GetList]` | The collection envelope, the pagination parameters (page number or cursor) with their limits, the `sort` parameter with the accepted values |
| `#[MapFilter]`, `#[MapQueryString]` | One query parameter per property, `price[gte]` for nested properties |
| Validation constraints | JSON Schema keywords: `minLength`, `maximum`, `enum`, `format`... |
| Problems | The errors each operation can answer with, see below |

Every enabled format, `application/json` and `application/xml`, shares the same schemas.

Generic types written in PHPDoc are read too: `@return Page<BookView>` describes the items of a page, `@var list<string>` an array of strings.

### Validation constraints

The Symfony constraints of a DTO become JSON Schema keywords. For example:

```php
final readonly class CreateBook
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 200)]
        public string $title,
        #[Assert\Range(min: 1450, max: 2100)]
        public ?int $year = null,
    ) {
    }
}
```

`title` is required, with `minLength: 1` and `maxLength: 200`; `year` gets `minimum: 1450` and `maximum: 2100`. Constraints without a JSON Schema equivalent, such as `Callback`, `Expression` or your own, are left out: the document may be less strict than the validation, never stricter. [ADR 0014](../adr/0014-openapi.md) lists every translated constraint.

### Problems

The `Problem` schema is shared, in `application/problem+json` and `application/problem+xml`. Each operation lists the problems it can produce:

- `400` for an invalid filter, sort order or page;
- `400`, `415` and `422` for a request body that is malformed, in an unsupported format or invalid;
- `406` when the format is negotiated;
- the exceptions declared with `#[ApiDoc(problems: [...])]`, see below.

An exception with a [`#[Problem]`](errors.md) type gets its own schema, extending `Problem` with its `type`, its `title` and its public properties.

## Descriptions

The summary and description of an operation come from the PHPDoc of the controller method, or of the DTO declaring the route: the first paragraph is the summary, the following ones the description. Path parameters are described by the `@param` tags of the method, properties by their own PHPDoc, and `@deprecated` marks the operation as deprecated.

```php
/**
 * Read a book.
 *
 * The book is returned with its author.
 *
 * @param int $id Identifier of the book
 */
#[Get('/books/{id}')]
public function show(int $id): BookView
```

The operations are grouped by tag: the short name of the controller, or of the DTO, without the `Controller` suffix (`Book` for `BookController`).

## `#[ApiDoc]`

`#[ApiDoc]` completes what code cannot express. It goes on a controller method, a controller class, for all its operations, or a DTO declaring routes; the method takes precedence over the class.

```php
use Ostrel\Attribute\ApiDoc;

#[ApiDoc(summary: 'Read a book', tags: ['Catalog'], problems: [BookNotFound::class])]
#[Get('/books/{id}')]
public function show(int $id): BookView
```

| Argument | Meaning | Default |
|---|---|---|
| `summary` | Short summary | The first paragraph of the PHPDoc |
| `description` | Longer description | The following paragraphs of the PHPDoc |
| `tags` | Tags grouping the operation | The short name of the controller or DTO |
| `deprecated` | Whether the operation is deprecated | The `@deprecated` tag of the PHPDoc |
| `problems` | Exceptions the operation may answer with | None |
| `hidden` | Whether the operation is left out of the document, such as an internal or administration route | `false` |

The status of a declared exception comes from `framework.exceptions`, then from its `#[Problem]`, then from the exception itself when it is an HTTP exception built without arguments, such as `NotFoundHttpException`; `500` when it is not an HTTP exception. The Symfony exceptions built with arguments, `UnauthorizedHttpException` and `MethodNotAllowedHttpException`, are known too. Another HTTP exception that receives its status in its constructor stops the build of the document: declare its status with `#[Problem(status: ...)]`.

The document describes one operation per path and method. Two routes sharing both, which differ by their host or their condition only, stop the build of the document: leave one out with `#[ApiDoc(hidden: true)]`.

## Processors

For what Ostrel cannot know, such as security schemes, servers or examples, a service implementing `OpenApiProcessorInterface` receives the document and returns it changed:

```php
namespace App\OpenApi;

use Ostrel\OpenApi\OpenApiProcessorInterface;

final class SecurityProcessor implements OpenApiProcessorInterface
{
    public function process(array $document): array
    {
        $document['components']['securitySchemes']['bearer'] = ['type' => 'http', 'scheme' => 'bearer'];
        $document['security'] = [['bearer' => []]];

        return $document;
    }
}
```

Processors are autoconfigured, and run by decreasing priority of their `ostrel.openapi.processor` tag. They run when the document is built, not on each request. In the array they receive, empty JSON objects are `\stdClass` instances.

## Checking the document in CI

Dumping the document in CI and comparing it with the previous release shows every change of the API contract, including the ones that would break clients:

```bash
php bin/console ostrel:openapi:dump --output=openapi.json
git diff --exit-code openapi.json
```

`ostrel.openapi.enabled: false` turns the generation off. See [Configuration](../configuration.md).

The design is described in [ADR 0014](../adr/0014-openapi.md).

[openapi]: https://spec.openapis.org/oas/v3.1.2.html
