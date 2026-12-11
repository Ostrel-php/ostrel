# Ostrel Architecture

Ostrel is a lightweight API framework built on Symfony. It sits between [FOSRestBundle][fosrest] and [API Platform][apiplatform]: controllers stay explicit and hand-written, while the framework provides the tooling around them (response handling, errors, pagination, filtering, OpenAPI, code generation).

- **Composer package:** `ostrel-php/ostrel`
- **PHP namespace:** `Ostrel\`
- **Requirements:** PHP 8.4.28+, 8.5.13+ or 8.6 (see [ADR 0003](adr/0003-php-version-strategy.md)), [Symfony 8.2][symfony]
- **License:** MPL-2.0 (see [ADR 0007](adr/0007-license.md))

## Positioning

| | FOSRestBundle | Ostrel | API Platform |
|---|---|---|---|
| Controllers | Hand-written | Hand-written, with tooling around them | Generated at runtime |
| Runtime magic | Almost none | None: generated code is plain, readable PHP | Significant (state, metadata, extensions) |
| OpenAPI, pagination, errors | Up to the developer | Provided | Provided |
| Doctrine coupling | None | Optional bridge | Strong by default |

Ostrel is not a reimplementation of API Platform. It does not expose entities automatically and has no runtime resource layer.

## Guiding principles

1. **Explicit over implicit.** The controller is the real entry point of a request. A developer can set a breakpoint in it and follow the whole flow.
2. **Code generation over runtime generation.** Scaffolding (`ostrel:make:*` commands) writes readable controllers and DTOs that the developer owns and versions.
3. **Build on Symfony.** Reuse `#[MapRequestPayload]`, `#[MapQueryString]`, Validator, Serializer and the existing error normalization. Ostrel only adds what is missing.
4. **DTO[^dto]-first.** Entities are never exposed directly. Input and output DTOs are distinct.
5. **Strictly stateless.** No mutable state survives between two requests, so Ostrel runs unchanged under [FrankenPHP worker mode][frankenphp-worker] and php-fpm.
6. **Modern PHP.** Ostrel uses PHP 8.4 and the newer APIs provided by the Symfony polyfills, with the same behavior on every supported version (see [ADR 0003](adr/0003-php-version-strategy.md)).
7. **Pay for what you use.** Every core feature can be disabled through configuration.

## Developer experience

```php
use Ostrel\Attribute\Get;
use Ostrel\Attribute\GetList;
use Ostrel\Attribute\Post;
use Ostrel\Pagination\Page;
use Ostrel\Pagination\Pagination;
use Ostrel\Sorting\Sort;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/books')]
final readonly class BookController
{
    public function __construct(private BookRepository $books) {}

    #[Get('/{id}')]
    public function show(Book $book): BookView
    {
        return BookView::from($book);
    }

    #[GetList('', sortable: ['title', 'publishedAt'], defaultSort: '-publishedAt')]
    public function list(Pagination $pagination, Sort $sort, #[MapQueryString] BookFilter $filter = new BookFilter()): Page
    {
        return $this->books->search($filter, $sort, $pagination);
    }

    #[Post('', status: 201)]
    public function create(#[MapRequestPayload] CreateBook $input): BookView
    {
        // ...
    }
}
```

Controllers return objects; Ostrel serializes them in the format negotiated from the `Accept` header (see [ADR 0009](adr/0009-view-layer.md)). The Symfony `#[Route]` attribute and the Ostrel HTTP verb attributes can be mixed freely (see [ADR 0005](adr/0005-routing-attributes.md)).

## Request lifecycle

```
Request
  -> Routing (Symfony #[Route] or Ostrel #[Get], #[Post], ...)
  -> Content negotiation (Accept header, 406 when no format is acceptable)
  -> Argument resolution (Symfony resolvers + Ostrel resolvers: Pagination, filters)
  -> Validation (Symfony Validator)
  -> Controller (user code)
  -> View listener (kernel.view): serialization with Symfony #[Serialize], status code
  -> Response

Any exception -> Error listener -> RFC 9457 Problem Details response
```

Errors follow [RFC 9457][rfc9457] (Problem Details for HTTP APIs).

## Core features

| Feature | Description |
|---|---|
| View layer | Implicit serialization of returned objects on top of Symfony `#[Serialize]`, content negotiation (JSON, XML), `status` argument on route attributes, Doctrine entity guard |
| Errors | RFC 9457 Problem Details in JSON or XML for every error, `#[Problem]` on exceptions, correlation identifier, validation of DTOs ([ADR 0010](adr/0010-error-handling.md)) |
| Pagination | `#[GetList]` collection routes, `Pagination` argument resolved from the query string, `Page<T>` result with metadata and links, partial pagination without count ([ADR 0011](adr/0011-collections-and-pagination.md)) |
| Filtering and sorting | Filter DTOs mapped by `#[MapQueryString]`, `?sort=-publishedAt,title` resolved into a `Sort` typed with `\SortDirection`, sortable fields declared on `#[GetList]` ([ADR 0013](adr/0013-filtering-and-sorting.md)) |
| [OpenAPI 3.1][openapi] | Specification built by reflection on routes, signatures, DTOs and constraints, computed at cache warmup |
| Routing attributes | `#[Get]`, `#[GetList]`, `#[Post]`, `#[Put]`, `#[Patch]`, `#[Delete]` alongside Symfony `#[Route]` |
| DTO routes | Routes declared on input DTOs, each handled by an explicit invokable handler ([ADR 0008](adr/0008-dto-routes.md)) |
| Maker | Generation of controllers, DTOs and handlers |

## Repository layout

```
src/                # ostrel-php/ostrel: core, maker and optional Doctrine bridge
sandbox/            # Symfony application used for demos and integration tests
tests/
docker/             # Dockerfile and PHP configuration
compose.yaml        # base services
compose.fpm.yaml    # php-fpm + nginx override
compose.frankenphp.yaml
docs/               # documentation pages and design documents
website/            # documentation site
```

## Runtimes

Ostrel supports FrankenPHP (classic and worker mode) and php-fpm + nginx. See [ADR 0004](adr/0004-dual-runtime.md).

## Architecture Decision Records

Design decisions are recorded as ADRs[^adr].

| ADR | Title |
|---|---|
| [0001](adr/0001-positioning.md) | Positioning: explicit controllers and code generation |
| [0002](adr/0002-dto-first.md) | DTO-first resources |
| [0003](adr/0003-php-version-strategy.md) | PHP version strategy |
| [0004](adr/0004-dual-runtime.md) | Dual runtime: FrankenPHP and php-fpm + nginx |
| [0005](adr/0005-routing-attributes.md) | Routing attributes |
| [0006](adr/0006-documentation-localization.md) | Documentation localization |
| [0007](adr/0007-license.md) | License: MPL-2.0 |
| [0008](adr/0008-dto-routes.md) | Routes declared on input DTOs |
| [0009](adr/0009-view-layer.md) | View layer |
| [0010](adr/0010-error-handling.md) | Error handling with RFC 9457 Problem Details |
| [0011](adr/0011-collections-and-pagination.md) | Collections and pagination |
| [0012](adr/0012-json-ld.md) | JSON-LD and Hydra (rejected) |
| [0013](adr/0013-filtering-and-sorting.md) | Filtering and sorting |
| [0014](adr/0014-openapi.md) | OpenAPI generation |
| [0015](adr/0015-feature-toggles-and-flex-recipe.md) | Feature toggles and Flex recipe |
| [0016](adr/0016-web-profiler-panel.md) | Web Profiler panel |
| [0017](adr/0017-maker.md) | Maker commands |
| [0018](adr/0018-partial-updates.md) | Partial updates |
| [0019](adr/0019-doctrine-bridge.md) | Doctrine bridge |
| [0020](adr/0020-documentation-site.md) | Documentation site |
| [0021](adr/0021-public-api-and-compatibility.md) | Public API and backward compatibility |
| [0022](adr/0022-cursor-pagination.md) | Cursor pagination |
| [0023](adr/0023-api-versioning.md) | API versioning |
| [0024](adr/0024-authentication-problems.md) | Authentication errors as problems |

[^dto]: Data Transfer Object: a plain object carrying data across a boundary, here between HTTP and the application.
[^adr]: Architecture Decision Record: a short document capturing one design decision, its context and its consequences.

[fosrest]: https://github.com/FriendsOfSymfony/FOSRestBundle
[apiplatform]: https://api-platform.com/
[symfony]: https://symfony.com/releases
[frankenphp-worker]: https://frankenphp.dev/docs/worker/
[rfc9457]: https://www.rfc-editor.org/rfc/rfc9457
[openapi]: https://spec.openapis.org/oas/v3.1.0
