---
title: Versions d'API
description: Servir plusieurs versions d'une API, chacune avec son document OpenAPI, et déprécier les anciennes.
source_blob: f6f469dd1ac0
---

Un changement incompatible demande une nouvelle version de l'API, servie à côté de la précédente jusqu'à ce que ses clients migrent. `#[ApiVersion]` place des routes dans une version : leur chemin reçoit le préfixe de la version, et chaque version reçoit son propre document OpenAPI.

Le versioning n'est activé que là où l'attribut est présent. Une API qui ne l'utilise pas garde ses chemins et son document, et ne reçoit aucun en-tête.

## Versionner des routes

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

- `#[ApiVersion]` se place sur une classe de controller, une méthode de controller ou un [DTO qui déclare des routes](dto-routes.md). Sur une méthode, il est prioritaire sur la classe.
- Le préfixe `/v{version}` précède tout le chemin, préfixe de la classe compris.
- Une version est composée de lettres, de chiffres, de `.`, de `_` et de `-` : `2`, `2.1` ou `2026-12`.
- Les routes de la classe déclarées avec un `#[Route]` Symfony sont versionnées aussi.
- Les routes sans l'attribut n'ont pas de version, comme `/health` : elles appartiennent à toutes les versions.

Plusieurs versions vivent généralement dans plusieurs controllers, pour que chacun évolue seul :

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

Une route qui ne change pas d'une version à l'autre les déclare toutes :

```php
#[Get('/authors', name: 'authors')]
#[ApiVersion('1', '2')]
public function authors(): array
```

Elle est alors enregistrée une fois par version, en `/v1/authors` et `/v2/authors`.

Le nom d'une route versionnée reçoit le suffixe de sa version : `authors_v1` et `authors_v2`, `books_show_v2`, ou `genres_v2.fr` pour une route localisée. Deux controllers de deux versions peuvent alors nommer une route de la même façon sans se remplacer. Générez leurs URL avec le nom suffixé ; les alias reçoivent aussi le suffixe.

Le préfixe se définit avec `ostrel.versioning.prefix`. Il doit commencer par `/` et contenir `{version}` :

```yaml
# config/packages/ostrel.yaml
ostrel:
    versioning:
        prefix: /api/v{version}
```

## Un document OpenAPI par version

Chaque version a son propre document [OpenAPI](openapi.md), avec les routes de la version et les routes sans version. Le document servi de la version `2` se trouve sous le préfixe de la version :

| Chemin | Document |
|---|---|
| `/openapi.json` | Les routes sans version |
| `/v1/openapi.json` | Version 1 |
| `/v2/openapi.json` | Version 2 |

```bash
php bin/console ostrel:openapi:dump --api-version=2
```

Comparer les documents de deux versions en CI montre ce qui a changé entre elles.

## Déprécier une version

Une version se déprécie dans la configuration, une seule fois pour toutes ses routes :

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

Chaque réponse d'une route de la version 1, erreurs comprises, en informe alors le client :

```http
HTTP/1.1 200 OK
Deprecation: @1796083200
Sunset: Wed, 30 Jun 2027 00:00:00 GMT
Link: <https://example.com/migrate-to-v2>; rel="deprecation"
```

- `Deprecation` ([RFC 9745][rfc9745]) donne la date de la dépréciation, sous la forme `@` suivi d'un timestamp Unix. `since` est obligatoire.
- `Sunset` ([RFC 8594][rfc8594]) donne la date après laquelle la version peut cesser de répondre. Il est facultatif, comme `link`.
- Les opérations de la version sont marquées `deprecated` dans son document OpenAPI.

Mettez les versions entre guillemets en YAML : sans guillemets, `2.1` serait lu comme un nombre. Les dates sont fixes, au format `YYYY-MM-DD` ou RFC 3339 (`2026-12-01T00:00:00+00:00`), et vérifiées au chargement de la configuration : une date relative comme `now` est refusée.

La conception est décrite dans l'[ADR 0023](../../adr/0023-api-versioning.md).

[rfc9745]: https://www.rfc-editor.org/rfc/rfc9745
[rfc8594]: https://www.rfc-editor.org/rfc/rfc8594
