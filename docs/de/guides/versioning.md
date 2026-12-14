---
title: API-Versionen
description: Mehrere Versionen einer API bereitstellen, jede mit ihrem OpenAPI-Dokument, und die alten als veraltet markieren.
source_blob: f6f469dd1ac0
---

Eine inkompatible Änderung erfordert eine neue Version der API, die neben der vorherigen bereitgestellt wird, bis deren Clients umgestiegen sind. `#[ApiVersion]` ordnet Routen einer Version zu: Ihr Pfad erhält das Präfix der Version, und jede Version erhält ihr eigenes OpenAPI-Dokument.

Die Versionierung ist nur dort aktiv, wo das Attribut gefunden wird. Eine API ohne es behält ihre Pfade und ihr Dokument und erhält keinen Header.

## Routen versionieren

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

- `#[ApiVersion]` steht auf einer Controller-Klasse, einer Controller-Methode oder einem [DTO, das Routen deklariert](dto-routes.md). Auf einer Methode hat es Vorrang vor der Klasse.
- Das Präfix `/v{version}` steht vor dem gesamten Pfad, einschließlich des Präfixes der Klasse.
- Eine Version besteht aus Buchstaben, Ziffern, `.`, `_` und `-`: `2`, `2.1` oder `2026-12`.
- Die mit einem Symfony-`#[Route]` deklarierten Routen der Klasse werden ebenfalls versioniert.
- Routen ohne das Attribut haben keine Version, etwa `/health`: Sie gehören zu jeder Version.

Mehrere Versionen liegen üblicherweise in mehreren Controllern, damit sich jede unabhängig weiterentwickelt:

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

Eine Route, die sich zwischen den Versionen nicht ändert, deklariert alle:

```php
#[Get('/authors', name: 'authors')]
#[ApiVersion('1', '2')]
public function authors(): array
```

Sie wird dann einmal pro Version registriert, als `/v1/authors` und `/v2/authors`.

Der Name einer versionierten Route erhält das Suffix ihrer Version: `authors_v1` und `authors_v2`, `books_show_v2` oder `genres_v2.fr` für eine lokalisierte Route. Zwei Controller zweier Versionen können eine Route dann gleich benennen, ohne sich gegenseitig zu ersetzen. Erzeuge ihre URLs mit dem Namen samt Suffix; auch Aliase erhalten das Suffix.

Das Präfix wird mit `ostrel.versioning.prefix` festgelegt. Es muss mit `/` beginnen und `{version}` enthalten:

```yaml
# config/packages/ostrel.yaml
ostrel:
    versioning:
        prefix: /api/v{version}
```

## Ein OpenAPI-Dokument pro Version

Jede Version hat ihr eigenes [OpenAPI](openapi.md)-Dokument, mit den Routen der Version und den Routen ohne Version. Das bereitgestellte Dokument der Version `2` liegt unter dem Präfix der Version:

| Pfad | Dokument |
|---|---|
| `/openapi.json` | Die Routen ohne Version |
| `/v1/openapi.json` | Version 1 |
| `/v2/openapi.json` | Version 2 |

```bash
php bin/console ostrel:openapi:dump --api-version=2
```

Werden die Dokumente zweier Versionen in der CI verglichen, wird sichtbar, was sich zwischen ihnen geändert hat.

## Eine Version als veraltet markieren

Eine Version wird in der Konfiguration als veraltet markiert, einmal für alle ihre Routen:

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

Jede Antwort einer Route der Version 1, Fehler eingeschlossen, teilt dies dann dem Client mit:

```http
HTTP/1.1 200 OK
Deprecation: @1796083200
Sunset: Wed, 30 Jun 2027 00:00:00 GMT
Link: <https://example.com/migrate-to-v2>; rel="deprecation"
```

- `Deprecation` ([RFC 9745][rfc9745]) gibt das Datum der Deprecation an, als `@` gefolgt von einem Unix-Zeitstempel. `since` ist erforderlich.
- `Sunset` ([RFC 8594][rfc8594]) gibt das Datum an, nach dem die Version nicht mehr antworten könnte. Es ist optional, wie `link`.
- Die Operationen der Version werden in ihrem OpenAPI-Dokument als `deprecated` markiert.

Setze die Versionen in YAML in Anführungszeichen: Ohne sie würde `2.1` als Zahl gelesen. Die Datumsangaben sind fest, als `YYYY-MM-DD` oder RFC 3339 (`2026-12-01T00:00:00+00:00`), und werden beim Laden der Konfiguration geprüft: Ein relatives Datum wie `now` wird abgelehnt.

Das Design ist in [ADR 0023](../../adr/0023-api-versioning.md) beschrieben.

[rfc9745]: https://www.rfc-editor.org/rfc/rfc9745
[rfc8594]: https://www.rfc-editor.org/rfc/rfc8594
