<h1 align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/assets/logo-dark.svg">
    <img src="docs/assets/logo.svg" alt="Ostrel" width="480">
  </picture>
</h1>

**English** | [Français][fr] | [Español][es] | [Italiano][it] | [Deutsch][de] | [Português (Brasil)][pt-br]

Ostrel is a lightweight API framework built on [Symfony][symfony]. It sits between [FOSRestBundle][fosrest] and [API Platform][apiplatform]: your controllers stay explicit and hand-written, and Ostrel provides the tooling around them.

> **Status:** Ostrel is in its 0.x versions. It is usable, but its API may change between two minor versions: read the [changelog][changelog] before upgrading.

## Why Ostrel?

- **Explicit:** the controller is the real entry point of every request. No hidden runtime layer between the HTTP request and your code.
- **Code generation over runtime magic:** scaffolding commands generate plain, readable PHP that you own.
- **DTO[^dto]-first:** entities are never exposed directly.
- **Built on Symfony:** Ostrel reuses Symfony components and only adds what is missing.
- **Modern PHP:** written for PHP 8.4, with the same behavior on PHP 8.5 and 8.6.
- **Runtime agnostic:** runs on [FrankenPHP][frankenphp] (including worker mode) and on php-fpm + nginx.

## Features

- HTTP verb attributes (`#[Get]`, `#[GetList]`, `#[Post]`, `#[Put]`, `#[Patch]`, `#[Delete]`) alongside Symfony `#[Route]`
- Routes declared on input DTOs, each handled by an explicit handler
- Automatic serialization of returned objects, in JSON or XML depending on the `Accept` header
- Error responses following [RFC 9457][rfc9457] (Problem Details)
- Pagination, filtering and sorting of collections
- Partial updates with `PATCH`, where an absent field differs from `null`
- [OpenAPI 3.1][openapi] document generated from your code
- Maker commands for controllers, DTOs, filters, handlers and complete CRUD APIs
- Web Profiler panel
- Optional Doctrine bridge: filters, sorting and pagination of a `QueryBuilder`

## A glimpse

```php
#[Route('/books')]
final readonly class BookController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ObjectMapperInterface $objectMapper,
    ) {
    }

    #[Get('/{id:book}')]
    public function show(Book $book): BookView
    {
        return $this->objectMapper->map($book, BookView::class);
    }

    #[Post('', status: 201)]
    public function create(#[MapRequestPayload] CreateBook $input): BookView
    {
        $book = $this->objectMapper->map($input, Book::class);
        $this->entityManager->persist($book);
        $this->entityManager->flush();

        return $this->objectMapper->map($book, BookView::class);
    }
}
```

## Requirements

- PHP 8.4.28 or higher on the 8.4 branch, 8.5.13 or higher on the 8.5 branch, or PHP 8.6
- Symfony 8.2
- Doctrine ORM 3.7 or higher, only for the Doctrine bridge and `ostrel:make:crud`

## Installation

Install Ostrel with [Symfony Flex][flex]: declare the Ostrel recipe repository once in the `composer.json` of your application, then require the package.

```json
{
    "extra": {
        "symfony": {
            "endpoint": [
                "https://api.github.com/repos/Ostrel-php/recipes/contents/index.json",
                "flex://defaults"
            ]
        }
    }
}
```

```bash
composer require ostrel-php/ostrel
```

The recipe registers the bundle, creates `config/packages/ostrel.yaml` with the default configuration, and imports the routes declared on DTOs. Ostrel has its own recipe repository because the Symfony contributed recipes only accept MIT or BSD licensed packages.

Without Flex, register `Ostrel\OstrelBundle` in `config/bundles.php` and import the routes declared on DTOs:

```yaml
# config/routes/ostrel.yaml
ostrel_dto_routes:
    resource: ostrel.dto_routes
```

### Configuration

Every feature is enabled by default. The view layer, the error responses and the OpenAPI generation can each be disabled:

```yaml
# config/packages/ostrel.yaml
ostrel:
    errors: false
```

`bin/console config:dump-reference ostrel` lists every option with its default value.

## Quick start

Generate the API of a Doctrine entity:

```bash
composer require symfony/orm-pack
composer require --dev symfony/maker-bundle

php bin/console make:entity Book
php bin/console ostrel:make:crud Book --path=/books
```

Once the database is created, `/books` supports listing, reading, creating, replacing, partially updating and deleting. The generated code is yours: remove from the DTOs the properties that clients must not read or write, and protect the routes.

| Command | Purpose |
|---|---|
| `ostrel:make:crud` | Complete API of a Doctrine entity |
| `ostrel:make:controller` | Controller with an Ostrel route |
| `ostrel:make:dto` | Input or output DTO |
| `ostrel:make:filter` | Filter of a collection |
| `ostrel:make:handler` | Handler of a route declared on a DTO |
| `ostrel:openapi:dump` | OpenAPI document, in JSON or YAML |

### Doctrine lists

With DoctrineBundle, two services turn the filter, the sort and the page asked by the client into a query:

```php
final readonly class BookFilter
{
    public function __construct(
        #[FilterBy(FilterOperator::Contains)]
        public ?string $title = null,
        public ?int $year = null,
    ) {
    }
}

#[GetList('/books', sortable: ['title', 'year'], defaultSort: 'title')]
public function list(Pagination $pagination, Sort $sort, #[MapFilter] BookFilter $filter = new BookFilter()): Page
{
    $query = $this->books->createQueryBuilder('b');
    $this->queryFilter->apply($query, $filter);

    return $this->queryPaginator->paginate($query, $pagination, $sort, BookView::class);
}
```

`GET /books?title=dune&sort=-year&page=2` then works as expected. Nothing is applied implicitly: the query stays yours, and can have its own joins and conditions.

## Documentation

The guides and the configuration reference are on the [documentation site][site].

- [Architecture][architecture]
- [Roadmap][roadmap]
- [Changelog][changelog]
- [Architecture Decision Records][adr]

## License

Ostrel is released under the [Mozilla Public License 2.0][license] (MPL-2.0).

[^dto]: Data Transfer Object: a plain object carrying data between HTTP and the application.

[fr]: docs/fr/README.md
[es]: docs/es/README.md
[it]: docs/it/README.md
[de]: docs/de/README.md
[pt-br]: docs/pt-br/README.md
[symfony]: https://symfony.com/
[fosrest]: https://github.com/FriendsOfSymfony/FOSRestBundle
[apiplatform]: https://api-platform.com/
[frankenphp]: https://frankenphp.dev/
[rfc9457]: https://www.rfc-editor.org/rfc/rfc9457
[openapi]: https://spec.openapis.org/oas/v3.1.2.html
[flex]: https://symfony.com/doc/current/setup/flex.html
[site]: https://ostrel-php.github.io/ostrel/
[architecture]: docs/architecture.md
[roadmap]: docs/roadmap.md
[adr]: docs/adr/
[changelog]: CHANGELOG.md
[license]: LICENSE
