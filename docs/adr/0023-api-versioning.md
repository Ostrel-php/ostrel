# ADR 0023: API versioning

- **Status:** Accepted
- **Date:** 2026-12-11
- **Amended:** 2026-12-11 (every versioned name gets the version suffix, after the code review)
- **Amended:** 2026-12-14 (fixed dates only)

## Context

An API changes while its clients keep calling it: a breaking change needs a new version, served next to the previous one until its clients move. Symfony already routes `/v1/books` and `/v2/books` to different controllers with a `#[Route('/v1')]` prefix. What it does not give is the rest: an OpenAPI document per version, a way to tell clients that a version is going away, and a view of the version in the profiler.

Versions are carried by the path, the header or the media type. The path is visible, testable with any tool, cached without `Vary`, and explicit, as required by [ADR 0001](0001-positioning.md). Headers and media types are left out.

Measured on Symfony 8.2: the attribute route loader only reads the first `#[Route]` of a class (`AttributeClassLoader::getGlobals()`). A second class attribute extending `Route` cannot add a prefix next to an existing `#[Route('/books')]`.

## Decision

### Opt-in

Versioning is enabled by the `#[ApiVersion]` attribute, and only where it is found. An application without it is unchanged: same paths, same OpenAPI document, no header. There is no setting to turn it on.

```php
#[Route('/books')]
#[ApiVersion('2')]
final class BookController
{
    #[GetList('')]                     // GET /v2/books
    public function list(...): Page {}
}
```

### The attribute

- `Ostrel\Attribute\ApiVersion`, on a controller class, a controller method or an input DTO declaring routes. The method takes precedence over the class.
- It takes one or more versions: `#[ApiVersion('1', '2')]` serves an unchanged route in both versions.
- A version is a non-empty string of letters, digits, `.`, `_` or `-`, such as `2` or `2026-12`. An invalid version is refused when the attribute is built.

### Routes

- The prefix `/v{version}` is added before the path of each route of the version, class prefix included: `/v2/books`. It is set with `ostrel.versioning.prefix`, which must contain `{version}`.
- A route in several versions is registered once per version.
- The name of every versioned route, explicit or generated, gets the suffix `_v{version}`: `books_show_v2`, or `books_show_v2.fr` for a localized route. Two controllers of two versions naming a route alike, the natural layout, would otherwise replace each other silently. Aliases get the same suffix, and keep their deprecation.
- The version of the matched route is kept in a route default, internal like the others ([ADR 0021](0021-public-api-and-compatibility.md)).
- Ostrel replaces the class of the `routing.loader.attribute` service with a subclass applying the version, unless the application replaced it already. Routes declared with `#[Route]` only are versioned too when their class carries `#[ApiVersion]`. The prefix is given to its constructor: the loader keeps no state between requests ([ADR 0004](0004-dual-runtime.md)).

### OpenAPI

- Without `#[ApiVersion]`, the document is unchanged.
- With it, one document is built per version, at cache warmup. It holds the routes of the version and the routes without version, which belong to every version, such as `/health`.
- The document of version `2` is served at the served path with the version prefix: `/openapi.json` becomes `/v2/openapi.json`. The served path itself keeps describing the routes without version.
- `ostrel:openapi:dump --api-version=2` writes the document of a version.

### Deprecation

A version is deprecated in the configuration, once for all its routes:

```yaml
ostrel:
    versioning:
        deprecated:
            '1':
                since: '2026-12-01'
                sunset: '2027-06-30'
                link: 'https://example.com/migrate-to-v2'
```

- Every response of a route of the version gets the `Deprecation` header ([RFC 9745][rfc9745]), with the date as `@` followed by its Unix timestamp, and the `Sunset` header ([RFC 8594][rfc8594]) as an HTTP date when `sunset` is set.
- `link` adds `Link: <...>; rel="deprecation"`.
- Its operations are marked `deprecated` in the OpenAPI document of the version.
- Dates are fixed, as `YYYY-MM-DD` or RFC 3339, and checked when the configuration is loaded: a relative date such as `now` would change the headers on every request. Routes are only known when the router is warmed up: a deprecated version that no route declares is not reported.

### Profiler and maker

- The profiler panel shows the version of the route and its deprecation.
- `ostrel:make:crud --api-version=2` adds `#[ApiVersion('2')]` to the generated controller and DTOs.

## Consequences

- An application opts in route by route, and can version only part of its API.
- Clients see the version in every URL, and are warned of a deprecation in every response.
- Each version has its own contract in OpenAPI, which tools can compare.
- Ostrel depends on the attribute route loader of Symfony, a class it extends: a change there needs a change in Ostrel.
- `#[ApiVersion]`, the `versioning` configuration, the `/v{version}` document paths and the `--api-version` options join the public API ([ADR 0021](0021-public-api-and-compatibility.md)).

[rfc9745]: https://www.rfc-editor.org/rfc/rfc9745
[rfc8594]: https://www.rfc-editor.org/rfc/rfc8594
