<!-- source_blob: 10edbaa325ef -->
<h1 align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="../assets/logo-dark.svg">
    <img src="../assets/logo.svg" alt="Ostrel" width="480">
  </picture>
</h1>

[English][en] | [Français][fr] | [Español][es] | [Italiano][it] | **Deutsch** | [Português (Brasil)][pt-br]

Ostrel ist ein leichtgewichtiges API-Framework auf Basis von [Symfony][symfony]. Es liegt zwischen [FOSRestBundle][fosrest] und [API Platform][apiplatform]: Deine Controller bleiben explizit und von Hand geschrieben, und Ostrel liefert die Werkzeuge drumherum.

> **Status:** Ostrel befindet sich in den 0.x-Versionen. Es ist einsatzbereit, aber die API kann sich zwischen zwei Minor-Versionen ändern: Lies vor einem Upgrade das [Changelog][changelog].

## Warum Ostrel?

- **Explizit:** Der Controller ist der tatsächliche Einstiegspunkt jeder Anfrage. Keine versteckte Schicht zwischen der HTTP-Anfrage und deinem Code.
- **Codegenerierung statt Laufzeitmagie:** Scaffolding-Befehle erzeugen einfachen, lesbaren PHP-Code, der dir gehört.
- **DTO[^dto] zuerst:** Entitäten werden nie direkt nach außen gegeben.
- **Auf Symfony aufgebaut:** Ostrel nutzt die Symfony-Komponenten wieder und ergänzt nur, was fehlt.
- **Modernes PHP:** für PHP 8.4 geschrieben, mit demselben Verhalten unter PHP 8.5 und 8.6.
- **Laufzeitunabhängig:** läuft mit [FrankenPHP][frankenphp] (einschließlich Worker-Modus) und mit php-fpm + nginx.

## Funktionen

- Attribute pro HTTP-Verb (`#[Get]`, `#[GetList]`, `#[Post]`, `#[Put]`, `#[Patch]`, `#[Delete]`) neben dem Symfony-Attribut `#[Route]`
- Auf Eingabe-DTOs deklarierte Routen, jeweils von einem expliziten Handler verarbeitet
- Automatische Serialisierung zurückgegebener Objekte, je nach `Accept`-Header in JSON oder XML
- Fehlerantworten nach [RFC 9457][rfc9457] (Problem Details)
- Paginierung, Filterung und Sortierung von Collections
- Teilaktualisierungen mit `PATCH`, bei denen sich ein fehlendes Feld von `null` unterscheidet
- Aus deinem Code generiertes [OpenAPI 3.1][openapi]-Dokument
- Maker-Befehle für Controller, DTOs, Filter, Handler und vollständige CRUD-APIs
- Panel im Web Profiler
- Optionale Doctrine-Bridge: Filter, Sortierung und Paginierung eines `QueryBuilder`

## Ein erster Eindruck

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

## Voraussetzungen

- PHP 8.4.28 oder höher im 8.4-Zweig, 8.5.13 oder höher im 8.5-Zweig oder PHP 8.6
- Symfony 8.2
- Doctrine ORM 3.7 oder höher, nur für die Doctrine-Bridge und `ostrel:make:crud`

## Installation

Installiere Ostrel mit [Symfony Flex][flex]: Deklariere das Recipe-Repository von Ostrel einmalig in der `composer.json` deiner Anwendung und installiere anschließend das Paket.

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

Das Recipe registriert das Bundle, legt `config/packages/ostrel.yaml` mit der Standardkonfiguration an und importiert die auf DTOs deklarierten Routen. Ostrel hat ein eigenes Recipe-Repository, weil die beigesteuerten Recipes von Symfony nur Pakete unter MIT- oder BSD-Lizenz annehmen.

Ohne Flex registrierst du `Ostrel\OstrelBundle` in `config/bundles.php` und importierst die auf DTOs deklarierten Routen:

```yaml
# config/routes/ostrel.yaml
ostrel_dto_routes:
    resource: ostrel.dto_routes
```

### Konfiguration

Alle Funktionen sind standardmäßig aktiviert. Die View-Schicht, die Fehlerantworten und die OpenAPI-Generierung lassen sich jeweils einzeln deaktivieren:

```yaml
# config/packages/ostrel.yaml
ostrel:
    errors: false
```

`bin/console config:dump-reference ostrel` listet alle Optionen mit ihrem Standardwert auf.

## Schnellstart

Generiere die API einer Doctrine-Entität:

```bash
composer require symfony/orm-pack
composer require --dev symfony/maker-bundle

php bin/console make:entity Book
php bin/console ostrel:make:crud Book --path=/books
```

Sobald die Datenbank angelegt ist, kannst du über `/books` auflisten, lesen, erstellen, ersetzen, teilweise ändern und löschen. Der generierte Code gehört dir: Entferne aus den DTOs die Eigenschaften, die Clients weder lesen noch schreiben dürfen, und schütze die Routen.

| Befehl | Zweck |
|---|---|
| `ostrel:make:crud` | Vollständige API einer Doctrine-Entität |
| `ostrel:make:controller` | Controller mit einer Ostrel-Route |
| `ostrel:make:dto` | Eingabe- oder Ausgabe-DTO |
| `ostrel:make:filter` | Filter einer Collection |
| `ostrel:make:handler` | Handler einer auf einem DTO deklarierten Route |
| `ostrel:openapi:dump` | OpenAPI-Dokument, in JSON oder YAML |

### Listen mit Doctrine

Mit dem DoctrineBundle übersetzen zwei Services den Filter, die Sortierung und die Seite, die der Client anfordert, in eine Abfrage:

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

`GET /books?title=dune&sort=-year&page=2` funktioniert dann wie erwartet. Nichts wird implizit angewendet: Die Abfrage bleibt deine, mit eigenen Joins und Bedingungen.

## Dokumentation

Die Anleitungen und die Konfigurationsreferenz stehen auf der [Dokumentationsseite][site].

Die Designdokumente sind nur auf Englisch verfügbar.

- [Architektur][architecture]
- [Roadmap][roadmap]
- [Changelog][changelog]
- [Architecture Decision Records][adr]

## Lizenz

Ostrel wird unter der [Mozilla Public License 2.0][license] (MPL-2.0) veröffentlicht.

[^dto]: Data Transfer Object: ein einfaches Objekt, das Daten zwischen HTTP und der Anwendung transportiert.

[en]: ../../README.md
[fr]: ../fr/README.md
[es]: ../es/README.md
[it]: ../it/README.md
[pt-br]: ../pt-br/README.md
[symfony]: https://symfony.com/
[fosrest]: https://github.com/FriendsOfSymfony/FOSRestBundle
[apiplatform]: https://api-platform.com/
[frankenphp]: https://frankenphp.dev/
[rfc9457]: https://www.rfc-editor.org/rfc/rfc9457
[openapi]: https://spec.openapis.org/oas/v3.1.2.html
[flex]: https://symfony.com/doc/current/setup/flex.html
[site]: https://ostrel-php.github.io/ostrel/
[architecture]: ../architecture.md
[roadmap]: ../roadmap.md
[adr]: ../adr/
[changelog]: ../../CHANGELOG.md
[license]: ../../LICENSE
