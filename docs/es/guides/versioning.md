---
title: Versiones de la API
description: Sirve varias versiones de una API, cada una con su documento OpenAPI, y marca las antiguas como obsoletas.
source_blob: f6f469dd1ac0
---

Un cambio incompatible necesita una nueva versión de la API, servida junto a la anterior hasta que sus clientes migren. `#[ApiVersion]` coloca rutas en una versión: su ruta recibe el prefijo de la versión, y cada versión recibe su propio documento OpenAPI.

El versionado solo se activa donde se encuentra el atributo. Una API sin él conserva sus rutas y su documento, y no recibe ninguna cabecera.

## Versionar las rutas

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

- `#[ApiVersion]` se coloca en una clase de controlador, en un método de controlador o en un [DTO que declara rutas](dto-routes.md). En un método, tiene prioridad sobre la clase.
- El prefijo `/v{version}` va delante de toda la ruta, prefijo de la clase incluido.
- Una versión se compone de letras, dígitos, `.`, `_` y `-`: `2`, `2.1` o `2026-12`.
- Las rutas de la clase declaradas con un `#[Route]` de Symfony también se versionan.
- Las rutas sin el atributo no tienen versión, como `/health`: pertenecen a todas las versiones.

Varias versiones suelen vivir en varios controladores, para que cada una evolucione por separado:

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

Una ruta que no cambia entre versiones las declara todas:

```php
#[Get('/authors', name: 'authors')]
#[ApiVersion('1', '2')]
public function authors(): array
```

Se registra entonces una vez por versión, como `/v1/authors` y `/v2/authors`.

El nombre de una ruta versionada recibe el sufijo de su versión: `authors_v1` y `authors_v2`, `books_show_v2`, o `genres_v2.fr` para una ruta localizada. Así, dos controladores de dos versiones pueden dar el mismo nombre a una ruta sin reemplazarse. Genera sus URL con el nombre con sufijo; los alias también reciben el sufijo.

El prefijo se define con `ostrel.versioning.prefix`. Debe empezar por `/` y contener `{version}`:

```yaml
# config/packages/ostrel.yaml
ostrel:
    versioning:
        prefix: /api/v{version}
```

## Un documento OpenAPI por versión

Cada versión tiene su propio documento [OpenAPI](openapi.md), con las rutas de la versión y las rutas sin versión. El documento servido de la versión `2` está bajo el prefijo de la versión:

| Ruta | Documento |
|---|---|
| `/openapi.json` | Las rutas sin versión |
| `/v1/openapi.json` | Versión 1 |
| `/v2/openapi.json` | Versión 2 |

```bash
php bin/console ostrel:openapi:dump --api-version=2
```

Comparar los documentos de dos versiones en la CI muestra qué ha cambiado entre ellas.

## Marcar una versión como obsoleta

Una versión se marca como obsoleta en la configuración, una sola vez para todas sus rutas:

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

Cada respuesta de una ruta de la versión 1, errores incluidos, lo indica entonces al cliente:

```http
HTTP/1.1 200 OK
Deprecation: @1796083200
Sunset: Wed, 30 Jun 2027 00:00:00 GMT
Link: <https://example.com/migrate-to-v2>; rel="deprecation"
```

- `Deprecation` ([RFC 9745][rfc9745]) da la fecha en que la versión pasó a estar obsoleta, como `@` seguido de un timestamp Unix. `since` es obligatorio.
- `Sunset` ([RFC 8594][rfc8594]) da la fecha a partir de la cual la versión puede dejar de responder. Es opcional, como `link`.
- Las operaciones de la versión se marcan como `deprecated` en su documento OpenAPI.

Pon las versiones entre comillas en YAML: sin comillas, `2.1` se leería como un número. Las fechas son fijas, como `YYYY-MM-DD` o RFC 3339 (`2026-12-01T00:00:00+00:00`), y se comprueban al cargar la configuración: se rechaza una fecha relativa como `now`.

El diseño se describe en el [ADR 0023](../../adr/0023-api-versioning.md).

[rfc9745]: https://www.rfc-editor.org/rfc/rfc9745
[rfc8594]: https://www.rfc-editor.org/rfc/rfc8594
