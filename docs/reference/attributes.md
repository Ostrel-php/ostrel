---
title: Attributes and classes
description: Every attribute of Ostrel, with its arguments, and the classes a controller receives or returns.
---

## Route attributes

`#[Get]`, `#[Post]`, `#[Put]`, `#[Patch]` and `#[Delete]`, in `Ostrel\Attribute`, declare a route with a fixed HTTP method. They go on a controller method, on a controller class for an invokable controller, or on an input DTO with `handler`. They are repeatable.

They take the arguments of the Symfony [`#[Route]`][symfony-route] attribute, except `methods`, plus:

| Argument | Type | Meaning |
|---|---|---|
| `status` | `?int` | Status code of the response. See [Responses and formats](../guides/responses.md#status-code) |
| `handler` | `?class-string` | Invokable class handling a route declared on a DTO. Only allowed on a class. See [Routes on DTOs](../guides/dto-routes.md) |

The Symfony arguments: `path`, `name`, `requirements`, `options`, `defaults`, `host`, `schemes`, `condition`, `priority`, `locale`, `format`, `utf8`, `stateless`, `firewall`, `env` and `alias`.

## `#[GetList]`

A `GET` route returning a collection. It takes the arguments of the route attributes, plus:

| Argument | Type | Default | Meaning |
|---|---|---|---|
| `pagination` | `bool\|'cursor'` | `true` | `true` for page numbers, `'cursor'` for cursors, `false` for none |
| `itemsPerPage` | `?int` | `ostrel.pagination.items_per_page` | Page size when the client gives none |
| `sortable` | `list<string>` | `[]` | Fields the client may sort on |
| `defaultSort` | `?string` | `null` | Sort order when the client gives none, such as `-year,title`. Only sortable fields |

An invalid value, such as a page size below 1 or a default sort on a field that is not sortable, is rejected when the attribute is read. See [Collections](../guides/collections.md).

## `#[MapFilter]`

On the filter argument of a collection route. The Symfony `#[MapQueryString]`, with the same arguments, except that `validationFailedStatusCode` defaults to `400` instead of `404`.

| Argument | Type | Default |
|---|---|---|
| `serializationContext` | `array` | `[]` |
| `validationGroups` | `string\|GroupSequence\|Closure\|array\|null` | `null` |
| `resolver` | `class-string` | `RequestPayloadValueResolver::class` |
| `validationFailedStatusCode` | `int` | `400` |
| `key` | `?string` | `null` |
| `mapWhenEmpty` | `bool` | `false` |

## `#[Problem]`

On an exception class, declares its [RFC 9457][rfc9457] problem type. Inherited by subclasses.

| Argument | Type | Default | Meaning |
|---|---|---|---|
| `type` | `?string` | `about:blank` | URI identifying the problem type |
| `title` | `?string` | The reason phrase of the status | Short summary of the problem type |
| `status` | `?int` | The status of the exception | Status code; `framework.exceptions` takes precedence |

The message of the exception becomes `detail`, and its public properties extension members, except `instance`. See [Errors](../guides/errors.md).

## `#[ApiDoc]`

On a controller method, a controller class or a DTO declaring routes, completes the OpenAPI description. The method takes precedence over the class.

| Argument | Type | Default |
|---|---|---|
| `summary` | `?string` | The first paragraph of the PHPDoc |
| `description` | `?string` | The following paragraphs of the PHPDoc |
| `tags` | `?list<string>` | The short name of the controller or DTO |
| `deprecated` | `?bool` | The `@deprecated` tag of the PHPDoc |
| `problems` | `list<class-string<Throwable>>` | `[]` |

See [OpenAPI](../guides/openapi.md).

## `#[ApiVersion]`

On a controller class, a controller method or a DTO declaring routes, serves the routes in one or more versions of the API, under the prefix of each version. The method takes precedence over the class.

| Argument | Type | Meaning |
|---|---|---|
| `...$versions` | `string` | One or more versions, made of letters, digits, `.`, `_` and `-` |

See [API versions](../guides/versioning.md).

## `#[FilterBy]`

In `Ostrel\Bridge\Doctrine`. On a property of a filter DTO, tells `QueryFilter` how to compare it.

| Argument | Type | Default | Meaning |
|---|---|---|---|
| `operator` | `FilterOperator` | `FilterOperator::Equal` | `Equal`, `GreaterThan`, `GreaterThanOrEqual`, `LessThan`, `LessThanOrEqual`, `Contains`, `StartsWith` |
| `field` | `?string` | The name of the property | Field of the root entity, or DQL path such as `a.name` |
| `apply` | `bool` | `true` | `false` leaves the property to the application |

See [Lists with the bridge](../doctrine/lists.md).

## Controller arguments

| Class | Available on | Content |
|---|---|---|
| `Ostrel\Pagination\Pagination` | `#[GetList]` routes paginated by page number | `page`, `itemsPerPage`, `offset()`, `limit()` |
| `Ostrel\Pagination\CursorPagination` | `#[GetList]` routes with `pagination: 'cursor'` | `cursor`, `null` for the first page, and `itemsPerPage` |
| `Ostrel\Sorting\Sort` | `#[GetList]` routes with `sortable` fields | A list of `SortField`, each with a `field` and a `\SortDirection`; `direction($field)`, `isEmpty()` |

Asking for one of them on another route is an error.

## Results

`Ostrel\Pagination\Page`, returned by paginated `#[GetList]` routes:

| Member | Meaning |
|---|---|
| `new Page($items, $pagination, $totalItems = null)` | A page, with or without a total |
| `Page::fromArray($items, $pagination)` | Slices a list held in memory |
| `withItems($items)` | The same page with other items, such as output DTOs |
| `items`, `pagination`, `totalItems` | The items, the pagination and the total |
| `totalPages()`, `hasPrevious()`, `hasNext()` | Computed from the above |

`Page` is generic: `@return Page<BookView>` gives the type of the items to OpenAPI.

`Ostrel\Pagination\CursorPage`, returned by routes with `pagination: 'cursor'`, is generic too:

| Member | Meaning |
|---|---|
| `new CursorPage($items, $pagination, $next = null, $previous = null)` | A page, with the cursors of the next and previous pages |
| `withItems($items)` | The same page with other items, such as output DTOs |
| `items`, `pagination`, `next`, `previous` | The items, the pagination and the cursors, `null` when there is no such page |

## Services

| Service | Use |
|---|---|
| `Ostrel\Bridge\Doctrine\QueryFilter` | `apply(QueryBuilder $query, object $filter)`: adds the conditions of a filter DTO |
| `Ostrel\Bridge\Doctrine\QueryPaginator` | `paginate(QueryBuilder $query, Pagination $pagination, ...)`: sorts, paginates and maps a query. `paginateByCursor(QueryBuilder $query, CursorPagination $pagination, ...)` does the same with a cursor |
| `Ostrel\OpenApi\OpenApiProcessorInterface` | Implemented by your services to change the OpenAPI document |
| `Ostrel\Security\UnauthorizedHandler` | Entry point and failure handler of a Symfony Security firewall, answering `401` as problems. Registered as `ostrel.security.unauthorized_handler` when `symfony/security-http` is installed, see [Authentication](../cookbook/authentication.md) |

`Ostrel\Security\UnauthorizedException`, the `401` problem it throws, can be listed in `#[ApiDoc(problems: [...])]`.

## Commands

| Command | Use |
|---|---|
| `ostrel:openapi:dump` | Writes the OpenAPI document. Options: `--format=json\|yaml`, `--output=<file>`, `--api-version=<version>` |
| `ostrel:make:*` | Generate code, see [Maker commands](../tools/maker.md) |

## Backward compatibility

The attributes, classes and services on this page, `Ostrel\OstrelBundle`, the [configuration](../configuration.md) keys and the commands form the public API of Ostrel. So does the HTTP behavior: query parameters, collection envelope, `Link` headers, status codes and members of problem responses.

From version 1.0, a minor version never breaks the public API. A feature is only removed in a major version, after a minor version where it triggers a deprecation. Before 1.0, a minor version may still break it: the changelog then says what to change.

Every other class is marked `@internal`, and PHPStan reports its use in your code. Not covered: the code written by the maker, which belongs to your application, the content of the OpenAPI document, the profiler panel and the error messages.

The policy is described in [ADR 0021](../adr/0021-public-api-and-compatibility.md).

[symfony-route]: https://symfony.com/doc/current/routing.html
[rfc9457]: https://www.rfc-editor.org/rfc/rfc9457
