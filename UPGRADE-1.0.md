# Upgrading from 0.2 to 1.0

Version 1.0 starts the backward compatibility promise: from now on, a minor version never breaks the public API ([ADR 0021][adr-0021]). The changes below are those of 0.2.0 to 1.0.0 that may need a change in your application. The new features are listed in the [changelog](CHANGELOG.md).

## Dependencies

| Package | Minimum version | Why |
|---|---|---|
| `doctrine/orm` | 3.7.6 | Earlier 3.7 versions fail to paginate by cursor on a joined field |
| `doctrine/doctrine-bundle` | 3.1 | 3.0 does not support Symfony 8 |
| `symfony/translation-contracts` | 2.5.4, or 3.5 | Earlier versions trigger deprecations on PHP 8.4 |

Run `composer update` if Composer refuses the upgrade because of one of them.

## Internal classes

Only the classes described in the [reference](docs/reference/attributes.md#backward-compatibility) are public: the attributes, `Pagination`, `Page`, `CursorPagination`, `CursorPage`, `Sort`, `SortField`, `QueryFilter`, `QueryPaginator`, `OpenApiProcessorInterface`, `UnauthorizedHandler`, `UnauthorizedException` and `OstrelBundle`.

The other classes are now marked `@internal`, and PHPStan reports their use in your code. Among them, those an application could have used:

| Class | Instead |
|---|---|
| `Ostrel\OpenApi\OpenApiDocument`, `DocumentFactory` | The `ostrel:openapi:dump` command, the served path, or a processor implementing `OpenApiProcessorInterface` |
| `Ostrel\Pagination\PaginationSettings` | The `ostrel.pagination` configuration |
| `Ostrel\Pagination\Exception\InvalidPaginationException`, `Ostrel\Sorting\Exception\InvalidSortException`, `Ostrel\View\Exception\NotAcceptableFormatException` | The problem responses they produce: `400` and `406` |
| `Ostrel\View\FormatNegotiator` | The request format, `$request->getRequestFormat()` |

Service identifiers (`ostrel.*`), except `ostrel.security.unauthorized_handler`, and request attributes (`_ostrel_*`) are internal too.

## `GetList::$pagination`

The `pagination` property of `#[GetList]` is typed `bool|string`, instead of `bool`: it holds `'cursor'` on a route paginated by cursor. Code reading the attribute, such as a route loader or a listener, must not assume a boolean.

## OpenAPI: exceptions of `#[ApiDoc]`

An HTTP exception of your application listed in `#[ApiDoc(problems: [...])]` whose status cannot be known without building it used to be described as a `500`. It now stops the build of the document. Declare its status:

```php
#[Problem(status: 402)]
final class PaymentFailed extends HttpException
{
    public function __construct(string $reason)
    {
        parent::__construct(402, $reason);
    }
}
```

The Symfony exceptions built with arguments, such as `UnauthorizedHttpException`, are described with their status.

## Doctrine bridge

`QueryPaginator::paginate()` refuses to count a query that does not select its root entity, such as `select('b.id', 'b.title')`, with a `LogicException`. Doctrine could not count it anyway: it failed with a less clear error. Pass `count: false` to paginate it without total, from Doctrine ORM 3.8.

## Route loader

To apply `#[ApiVersion]`, Ostrel replaces the class of the `routing.loader.attribute` service with a subclass. An application that replaced this class itself keeps it, and versioning then does not apply to its controllers.

[adr-0021]: docs/adr/0021-public-api-and-compatibility.md
