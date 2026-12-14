---
title: OpenAPI
description: Das OpenAPI-3.1-Dokument deiner API, aus dem Code generiert.
source_blob: 1ff7a87df3b3
---

Ostrel generiert das [OpenAPI 3.1][openapi]-Dokument deiner API aus dem, was der Code bereits deklariert: Routen, Payloads, Ausgabe-DTOs, Validierungs-Constraints, Collections und Probleme. Es ist kein OpenAPI-Attribut nötig.

## Das Dokument abrufen

Das Dokument wird beim Aufwärmen des Caches erstellt, nie während einer Anfrage. Im Debug-Modus wird es neu erstellt, wenn sich eine Route oder eine beschriebene Klasse ändert.

Schreibe es auf die Standardausgabe oder in eine Datei, für die CI, Exporte und die Generierung von Clients:

```bash
php bin/console ostrel:openapi:dump
php bin/console ostrel:openapi:dump --output=openapi.json
php bin/console ostrel:openapi:dump --format=yaml   # Needs symfony/yaml
```

Stelle es über HTTP bereit, indem du seinen Pfad festlegst:

```yaml
# config/packages/ostrel.yaml
ostrel:
    openapi:
        path: /openapi.json
        info:
            title: Library API
            version: 1.2.0
            description: Books and authors.
```

Der Pfad ist standardmäßig nicht gesetzt, damit die Oberfläche der API nicht versehentlich veröffentlicht wird. Das Dokument wird in JSON ausgeliefert, von einer Route der Ressource `ostrel.dto_routes`, die jede Ostrel-Anwendung importiert. Symfony Security gilt für sie wie für jede Route: Schütze sie mit `access_control`.

```yaml
# config/packages/security.yaml
security:
    access_control:
        - { path: ^/openapi\.json$, roles: ROLE_ADMIN }
```

Es ist keine Dokumentationsoberfläche enthalten: Jeder OpenAPI-Viewer kann das Dokument lesen.

Mit [API-Versionen](versioning.md) hat jede Version ihr eigenes Dokument, bereitgestellt unter dem Präfix der Version (`/v2/openapi.json`) und mit `--api-version=2` geschrieben.

## Was beschrieben wird

Beschrieben werden nur die mit einem Ostrel-Attribut deklarierten Routen: Ein Symfony-`#[Route]` sagt nicht genug über seine Antworten aus. Ein Prozessor kann weitere hinzufügen (siehe unten).

| Quelle | Beschreibung |
|---|---|
| Route | Pfad, Methode und Pfadparameter; die `requirements` von String-Parametern werden zu einem `pattern` |
| `#[MapRequestPayload]` oder das DTO, das die Route deklariert | Request-Body |
| `#[MapUploadedFile]` | Ein `multipart/form-data`-Request-Body, eine binäre Eigenschaft pro Datei; die `mimeTypes` eines `File`-Constraints ergeben ihren Content-Type |
| Rückgabetyp oder das Ziel von `#[Serialize(map: ...)]` | Response-Body, mit dem Status der Route |
| `#[GetList]` | Die Collection-Hülle, die Paginierungsparameter (Seitennummer oder Cursor) mit ihren Grenzen, der Parameter `sort` mit den akzeptierten Werten |
| `#[MapFilter]`, `#[MapQueryString]` | Ein Query-Parameter pro Eigenschaft, `price[gte]` für verschachtelte Eigenschaften |
| Validierungs-Constraints | JSON-Schema-Schlüsselwörter: `minLength`, `maximum`, `enum`, `format`... |
| Probleme | Die Fehler, mit denen jede Operation antworten kann, siehe unten |

Alle aktivierten Formate, `application/json` und `application/xml`, teilen sich dieselben Schemas.

Auch in PHPDoc geschriebene generische Typen werden gelesen: `@return Page<BookView>` beschreibt die Einträge einer Seite, `@var list<string>` ein Array von Strings.

### Validierungs-Constraints

Die Symfony-Constraints eines DTOs werden zu JSON-Schema-Schlüsselwörtern. Zum Beispiel:

```php
final readonly class CreateBook
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 200)]
        public string $title,
        #[Assert\Range(min: 1450, max: 2100)]
        public ?int $year = null,
    ) {
    }
}
```

`title` ist erforderlich, mit `minLength: 1` und `maxLength: 200`; `year` erhält `minimum: 1450` und `maximum: 2100`. Constraints ohne Entsprechung in JSON Schema, etwa `Callback`, `Expression` oder deine eigenen, werden weggelassen: Das Dokument kann weniger streng sein als die Validierung, nie strenger. [ADR 0014](../../adr/0014-openapi.md) listet alle übersetzten Constraints auf.

### Probleme

Das Schema `Problem` wird gemeinsam genutzt, in `application/problem+json` und `application/problem+xml`. Jede Operation listet die Probleme auf, die sie erzeugen kann:

- `400` für einen ungültigen Filter, eine ungültige Sortierreihenfolge oder Seite;
- `400`, `415` und `422` für einen Request-Body, der fehlerhaft, in einem nicht unterstützten Format oder ungültig ist;
- `406`, wenn das Format ausgehandelt wird;
- die mit `#[ApiDoc(problems: [...])]` deklarierten Exceptions, siehe unten.

Eine Exception mit einem [`#[Problem]`](errors.md)-Typ erhält ein eigenes Schema, das `Problem` um ihren `type`, ihren `title` und ihre öffentlichen Eigenschaften erweitert.

## Beschreibungen

Zusammenfassung und Beschreibung einer Operation stammen aus dem PHPDoc der Controller-Methode oder des DTOs, das die Route deklariert: Der erste Absatz ist die Zusammenfassung, die folgenden bilden die Beschreibung. Pfadparameter werden durch die `@param`-Tags der Methode beschrieben, Eigenschaften durch ihr eigenes PHPDoc, und `@deprecated` markiert die Operation als veraltet.

```php
/**
 * Read a book.
 *
 * The book is returned with its author.
 *
 * @param int $id Identifier of the book
 */
#[Get('/books/{id}')]
public function show(int $id): BookView
```

Die Operationen werden nach Tag gruppiert: dem Kurznamen des Controllers oder des DTOs, ohne das Suffix `Controller` (`Book` für `BookController`).

## `#[ApiDoc]`

`#[ApiDoc]` ergänzt, was sich im Code nicht ausdrücken lässt. Es steht auf einer Controller-Methode, auf einer Controller-Klasse (für alle ihre Operationen) oder auf einem DTO, das Routen deklariert; die Methode hat Vorrang vor der Klasse.

```php
use Ostrel\Attribute\ApiDoc;

#[ApiDoc(summary: 'Read a book', tags: ['Catalog'], problems: [BookNotFound::class])]
#[Get('/books/{id}')]
public function show(int $id): BookView
```

| Argument | Bedeutung | Standard |
|---|---|---|
| `summary` | Kurze Zusammenfassung | Der erste Absatz des PHPDoc |
| `description` | Längere Beschreibung | Die folgenden Absätze des PHPDoc |
| `tags` | Tags, die die Operation gruppieren | Der Kurzname des Controllers oder DTOs |
| `deprecated` | Ob die Operation veraltet ist | Das Tag `@deprecated` des PHPDoc |
| `problems` | Exceptions, mit denen die Operation antworten kann | Keine |
| `hidden` | Ob die Operation aus dem Dokument weggelassen wird, etwa eine interne oder Administrationsroute | `false` |

Der Status einer deklarierten Exception stammt aus `framework.exceptions`, dann aus ihrem `#[Problem]`, dann aus der Exception selbst, wenn sie eine ohne Argumente erzeugte HTTP-Exception ist, etwa `NotFoundHttpException`; `500`, wenn sie keine HTTP-Exception ist. Die mit Argumenten erzeugten Symfony-Exceptions `UnauthorizedHttpException` und `MethodNotAllowedHttpException` sind ebenfalls bekannt. Eine andere HTTP-Exception, die ihren Status in ihrem Konstruktor erhält, bricht die Erstellung des Dokuments ab: Deklariere ihren Status mit `#[Problem(status: ...)]`.

Das Dokument beschreibt eine Operation pro Pfad und Methode. Zwei Routen, die beide teilen und sich nur durch ihren Host oder ihre Bedingung unterscheiden, brechen die Erstellung des Dokuments ab: Lass eine mit `#[ApiDoc(hidden: true)]` weg.

## Prozessoren

Für das, was Ostrel nicht wissen kann, etwa Security Schemes, Server oder Beispiele, erhält ein Service, der `OpenApiProcessorInterface` implementiert, das Dokument und gibt es geändert zurück:

```php
namespace App\OpenApi;

use Ostrel\OpenApi\OpenApiProcessorInterface;

final class SecurityProcessor implements OpenApiProcessorInterface
{
    public function process(array $document): array
    {
        $document['components']['securitySchemes']['bearer'] = ['type' => 'http', 'scheme' => 'bearer'];
        $document['security'] = [['bearer' => []]];

        return $document;
    }
}
```

Prozessoren werden autokonfiguriert und in absteigender Priorität ihres Tags `ostrel.openapi.processor` ausgeführt. Sie laufen, wenn das Dokument erstellt wird, nicht bei jeder Anfrage. In dem Array, das sie erhalten, sind leere JSON-Objekte Instanzen von `\stdClass`.

## Das Dokument in der CI prüfen

Wird das Dokument in der CI ausgegeben und mit dem vorherigen Release verglichen, wird jede Änderung des API-Vertrags sichtbar, auch solche, die Clients brechen würden:

```bash
php bin/console ostrel:openapi:dump --output=openapi.json
git diff --exit-code openapi.json
```

`ostrel.openapi.enabled: false` schaltet die Generierung ab. Siehe [Konfiguration](../configuration.md).

Das Design ist in [ADR 0014](../../adr/0014-openapi.md) beschrieben.

[openapi]: https://spec.openapis.org/oas/v3.1.2.html
