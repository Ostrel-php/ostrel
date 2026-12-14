---
title: API versions
description: Serve several versions of an API, each with its OpenAPI document, and deprecate the old ones.
---

A breaking change needs a new version of the API, served next to the previous one until its clients move. `#[ApiVersion]` puts routes in a version: their path gets the prefix of the version, and each version gets its own OpenAPI document.

Versioning is only enabled where the attribute is found. An API without it keeps its paths and its document, and gets no header.

## Versioning routes

```php
use Ostrel\Attribute\ApiVersion;

#[Route('/books')]
#[ApiVersion('2')]
final class BookController
{
    #[Get('/{id:book}')]      // GET /v2/books/{id}
    public function show(Book $book): BookView
    {
        // ...
    }
}
```

- `#[ApiVersion]` goes on a controller class, a controller method or a [DTO declaring routes](dto-routes.md). On a method, it takes precedence over the class.
- The prefix `/v{version}` comes before the whole path, prefix of the class included.
- A version is made of letters, digits, `.`, `_` and `-`: `2`, `2.1` or `2026-12`.
- The routes of the class declared with a Symfony `#[Route]` are versioned too.
- Routes without the attribute have no version, such as `/health`: they belong to every version.

Several versions usually live in several controllers, so that each one evolves alone:

```php
#[Route('/books')]
#[ApiVersion('1')]
final class BookV1Controller
{
    // GET /v1/books/{id}
}

#[Route('/books')]
#[ApiVersion('2')]
final class BookV2Controller
{
    // GET /v2/books/{id}
}
```

A route that does not change between versions declares all of them:

```php
#[Get('/authors', name: 'authors')]
#[ApiVersion('1', '2')]
public function authors(): array
```

It is then registered once per version, as `/v1/authors` and `/v2/authors`.

The name of a versioned route gets the suffix of its version: `authors_v1` and `authors_v2`, `books_show_v2`, or `genres_v2.fr` for a localized route. Two controllers of two versions can then name a route alike without replacing each other. Generate their URLs with the suffixed name; aliases get the suffix too.

The prefix is set with `ostrel.versioning.prefix`. It must start with `/` and hold `{version}`:

```yaml
# config/packages/ostrel.yaml
ostrel:
    versioning:
        prefix: /api/v{version}
```

## One OpenAPI document per version

Each version has its own [OpenAPI](openapi.md) document, with the routes of the version and the routes without version. The served document of version `2` is under the prefix of the version:

| Path | Document |
|---|---|
| `/openapi.json` | The routes without version |
| `/v1/openapi.json` | Version 1 |
| `/v2/openapi.json` | Version 2 |

```bash
php bin/console ostrel:openapi:dump --api-version=2
```

Comparing the documents of two versions in CI shows what changed between them.

## Deprecating a version

A version is deprecated in the configuration, once for all its routes:

```yaml
# config/packages/ostrel.yaml
ostrel:
    versioning:
        deprecated:
            '1':
                since: '2026-12-01'
                sunset: '2027-06-30'
                link: 'https://example.com/migrate-to-v2'
```

Every response of a route of version 1, errors included, then tells the client:

```http
HTTP/1.1 200 OK
Deprecation: @1796083200
Sunset: Wed, 30 Jun 2027 00:00:00 GMT
Link: <https://example.com/migrate-to-v2>; rel="deprecation"
```

- `Deprecation` ([RFC 9745][rfc9745]) gives the date of the deprecation, as `@` followed by a Unix timestamp. `since` is required.
- `Sunset` ([RFC 8594][rfc8594]) gives the date after which the version may stop answering. It is optional, like `link`.
- The operations of the version are marked `deprecated` in its OpenAPI document.

Quote the versions in YAML: unquoted, `2.1` would be read as a number. The dates are fixed, as `YYYY-MM-DD` or RFC 3339 (`2026-12-01T00:00:00+00:00`), and checked when the configuration is loaded: a relative date such as `now` is refused.

The design is described in [ADR 0023](../adr/0023-api-versioning.md).

[rfc9745]: https://www.rfc-editor.org/rfc/rfc9745
[rfc8594]: https://www.rfc-editor.org/rfc/rfc8594
