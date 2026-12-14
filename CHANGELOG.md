# Changelog

The format is based on [Keep a Changelog][keep-a-changelog], and Ostrel follows [Semantic Versioning][semver]. From 1.0, a minor version never breaks the public API ([ADR 0021][adr-0021]).

## [1.0.1] - 2026-12-14

### Added

- **OpenAPI:** `#[ApiDoc(hidden: true)]` leaves an operation out of the document, such as an internal route.

### Changed

- **OpenAPI:** the document is served by a route of the `ostrel.dto_routes` resource instead of a listener running before the router: Symfony Security, such as `access_control`, now protects it.
- **OpenAPI:** two routes sharing a path and a method, which differ by their host or condition only, stop the build of the document instead of one replacing the other silently.
- **Negotiation:** a controller whose return type holds nothing to serialize, `Response`, `void`, `never` or `null`, is not negotiated: a `204` or a CSV export no longer gets a `406`.
- **Negotiation:** the format and the sort are checked after the firewall: a client without credentials gets a `401` from `access_control` instead of a `406` or a `400`.

### Fixed

- **Doctrine bridge:** a refused entity identifier or cursor no longer aborts the open transaction on PostgreSQL: the lookup runs in a savepoint.
- **Versioning:** the dates of a deprecated version must be fixed, as `YYYY-MM-DD` or RFC 3339. A relative date such as `now` changed the headers on every request.
- The reserved query parameters are also checked against the names given by `#[SerializedName]`.

## [1.0.0] - 2026-12-11

First stable version: the public API is covered by the backward compatibility promise. See [UPGRADE-1.0.md](UPGRADE-1.0.md) for the changes to make from 0.2.

### Added

- **Cursor pagination:** `#[GetList(pagination: 'cursor')]` routes receive a `CursorPagination` and return a `CursorPage`, with `first`, `prev` and `next` links and no total (ADR 0022). The cursor query parameter is set with `ostrel.pagination.cursor_parameter`.
- **Doctrine bridge:** `QueryPaginator::paginateByCursor()` paginates a query by cursor. A cursor built for another sort gives a `400` problem.
- `ostrel:make:crud --pagination=cursor` generates a list paginated by cursor.
- **API versions:** `#[ApiVersion]` serves routes under a version prefix, `/v2` by default, and suffixes their names with `_v2`, with one OpenAPI document per version and the `Deprecation` and `Sunset` headers for deprecated versions (ADR 0023). Without the attribute, nothing changes. `ostrel:make:crud --api-version` and `ostrel:openapi:dump --api-version` follow.
- **Security:** `ostrel.security.unauthorized_handler` answers missing or invalid credentials with a `401` problem, as entry point and failure handler of a Symfony Security firewall (ADR 0024).
- **OpenAPI:** the files of `#[MapUploadedFile]` are described as a `multipart/form-data` request body.

### Changed

- The public API is the one described by the user documentation. The other classes are marked `@internal` (ADR 0021).
- **OpenAPI:** the Symfony exceptions built with arguments, such as `UnauthorizedHttpException`, are described with their status. Another HTTP exception listed in `#[ApiDoc(problems: ...)]` whose status cannot be known stops the build of the document instead of being described as a `500`. Declare its status with `#[Problem(status: ...)]`.
- `QueryPaginator` refuses to count a query that does not select its root entity, with a clear message instead of an error of Doctrine. Pass `count: false` to paginate it.
- DoctrineBundle 3.1 is now the minimum version: 3.0 does not support Symfony 8. Doctrine ORM 3.7.6 is the minimum version: earlier 3.7 versions fail to paginate by cursor on a joined field. `symfony/translation-contracts` versions that trigger deprecations on PHP 8.4 are refused.

## [0.2.0] - 2026-12-10

### Added

- **Doctrine bridge:** `QueryPaginator` sorts and paginates a `QueryBuilder` as asked by the client, and returns a `Page` of output DTOs. `QueryFilter` turns a filter DTO into conditions, with `#[FilterBy]` to change the operator or the field.
- **OpenAPI:** on routes whose argument is an entity, the path variables have the type of the matching property, and the `404` response is described.

### Changed

- `Page` is covariant for static analysis: a `Page<BookView>` is accepted as a `Page<object>`. `Page::getIterator()` is typed `\Iterator` instead of `\ArrayIterator`.
- `ostrel:make:crud` generates a much shorter list, based on the Doctrine bridge. It no longer uses Doctrine APIs deprecated since ORM 3.7.
- Doctrine ORM 3.7 is now the minimum version.

### Fixed

- With PostgreSQL, a path variable that cannot identify an entity, such as a number out of range, gives a `404` problem instead of a `500`.
- Entities mapped in XML or PHP can no longer be serialized by mistake, like those mapped with attributes.
- A very large `page` query parameter gives a `400` problem instead of a `500`.

## [0.1.0] - 2026-12-10

First version. It requires Symfony 8.2 and PHP 8.4.28+, 8.5.13+ or 8.6.

### Added

- **Routing:** `#[Get]`, `#[GetList]`, `#[Post]`, `#[Put]`, `#[Patch]` and `#[Delete]` attributes, on controllers or on input DTOs with a handler.
- **View layer:** serialization of the objects returned by controllers, JSON and XML content negotiation, `status` argument, and protection against exposing Doctrine entities.
- **Errors:** RFC 9457 problem details, `#[Problem]` attribute on exceptions, and correlation identifier, also written to the logs with Monolog.
- **Collections:** `Pagination`, `Page` and `Sort`, with or without a total count, and filter DTOs mapped with `#[MapFilter]`.
- **Partial updates:** `PATCH` payloads where an absent field differs from `null`, checked when the container is compiled.
- **OpenAPI:** 3.1 document built from routes, types and validation constraints, `#[ApiDoc]` attribute, processors, `ostrel:openapi:dump` command and optional route.
- **Maker:** `ostrel:make:controller`, `ostrel:make:dto`, `ostrel:make:filter`, `ostrel:make:handler` and `ostrel:make:crud` commands, with MakerBundle.
- **Web Profiler:** Ostrel panel.
- **Configuration:** view layer, errors and OpenAPI can each be disabled; Symfony Flex recipe.
- **Runtimes:** tested on php-fpm and FrankenPHP, including worker mode.

[keep-a-changelog]: https://keepachangelog.com/en/1.1.0/
[semver]: https://semver.org/
[1.0.1]: https://github.com/Ostrel-php/ostrel/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/Ostrel-php/ostrel/compare/v0.2.0...v1.0.0
[0.2.0]: https://github.com/Ostrel-php/ostrel/compare/v0.1.0...v0.2.0
[0.1.0]: https://github.com/Ostrel-php/ostrel/releases/tag/v0.1.0
[adr-0021]: docs/adr/0021-public-api-and-compatibility.md
