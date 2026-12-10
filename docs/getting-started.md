---
title: Getting started
description: Install Ostrel and create a first API.
---

This page installs Ostrel in a Symfony application, then generates the API of a Doctrine entity.

## Requirements

- PHP 8.4.28 or higher on the 8.4 branch, 8.5.13 or higher on the 8.5 branch, or PHP 8.6
- Symfony 8.2
- Doctrine ORM 3.7 or higher, only to generate a CRUD API and to use the Doctrine bridge

## Installation

Ostrel has its own [Symfony Flex][flex] recipe repository. Declare it once in the `composer.json` of your application:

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

Then install the package:

```bash
composer require ostrel-php/ostrel
```

The recipe registers the bundle, and creates `config/packages/ostrel.yaml` and `config/routes/ostrel.yaml`.

### Without Flex

Register `Ostrel\OstrelBundle` in `config/bundles.php`, and import the routes declared on DTOs[^dto]:

```yaml
# config/routes/ostrel.yaml
ostrel_dto_routes:
    resource: ostrel.dto_routes
```

## A first API

Install Doctrine and MakerBundle, then create an entity:

```bash
composer require symfony/orm-pack
composer require --dev symfony/maker-bundle

php bin/console make:entity Book
```

Generate its API:

```bash
php bin/console ostrel:make:crud Book --path=/books
```

The command creates a controller, the DTOs and the filter of the list:

| File | Role |
|---|---|
| `src/Controller/BookController.php` | The six operations |
| `src/Dto/Book/CreateBook.php`, `ReplaceBook.php`, `UpdateBook.php` | What clients send |
| `src/Dto/Book/BookView.php` | What clients receive |
| `src/Filter/BookFilter.php` | The filters of the list |

Once the database is created, the API is ready:

| Request | Operation |
|---|---|
| `GET /books?sort=-id&page=2` | List, filtered, sorted and paginated |
| `GET /books/1` | Read |
| `POST /books` | Create |
| `PUT /books/1` | Replace |
| `PATCH /books/1` | Change some fields |
| `DELETE /books/1` | Delete |

:::caution
The generated DTOs hold every property of the entity. Remove those that clients must not read or write, and protect the routes: no access control is generated.
:::

The code belongs to your application: change it as you wish. The reasons behind this choice are in the [design documents](architecture.md).

## Next steps

- [Routes and controllers](guides/routing.md): write the routes yourself.
- [Collections](guides/collections.md): pagination, sorting and filters.
- [Lists with the bridge](doctrine/lists.md): change the filters of the generated list.
- [Configuration](configuration.md): every option of the bundle.

[^dto]: Data Transfer Object: a plain object carrying data between HTTP and the application.

[flex]: https://symfony.com/doc/current/setup/flex.html
