---
title: Maker-Befehle
description: Controller, DTOs, Filter, Handler und vollständige CRUD-APIs generieren.
source_blob: fa1a66d86a53
---

Ostrel generiert einfachen PHP-Code, der deiner Anwendung gehört: keine Basisklasse, nichts zur Laufzeit Generiertes. Die Befehle bauen auf dem [MakerBundle][maker-bundle] auf und existieren nur, wenn es installiert ist:

```bash
composer require --dev symfony/maker-bundle
```

| Befehl | Generiert |
|---|---|
| `ostrel:make:crud` | Alle Klassen, die eine Doctrine-Entität bereitstellen |
| `ostrel:make:controller` | Einen Controller mit einer Ostrel-Route |
| `ostrel:make:dto` | Ein Eingabe-, Teil- oder Ausgabe-DTO |
| `ostrel:make:filter` | Das Filter-DTO einer Collection |
| `ostrel:make:handler` | Einen Handler und seine Route auf einem Eingabe-DTO |

Führe einen Befehl ohne Argumente aus, um seine Fragen nacheinander zu beantworten. Eine vorhandene Datei wird nie überschrieben.

## `ostrel:make:crud`

Stellt eine Doctrine-Entität über sechs Operationen bereit:

```bash
php bin/console ostrel:make:crud Book --path=/books
```

| Operation | Route | Erfolg |
|---|---|---|
| Auflisten, gefiltert, sortiert und paginiert | `#[GetList('')]` | `200` |
| Lesen | `#[Get('/{id:book<\d+>}')]` | `200` |
| Erstellen | `#[Post('', status: 201)]` | `201` |
| Ersetzen | `#[Put('/{id:book<\d+>}')]` | `200` |
| Teilaktualisierung | `#[Patch('/{id:book<\d+>}')]` | `200` |
| Löschen | `#[Delete('/{id:book<\d+>}')]` | `204` |

Die Dateien:

```
src/Controller/BookController.php
src/Dto/Book/CreateBook.php
src/Dto/Book/ReplaceBook.php
src/Dto/Book/UpdateBook.php
src/Dto/Book/BookView.php
src/Filter/BookFilter.php
```

Der Controller verwendet Doctrine und die [Doctrine-Bridge](../doctrine/lists.md): Die Entität wird aus dem Pfad geladen, der ObjectMapper kopiert die Werte zwischen der Entität und den DTOs, und die Liste läuft über `QueryFilter` und `QueryPaginator`. Hier seine Liste:

```php
/**
 * @return Page<BookView>
 */
#[GetList('', sortable: ['id', 'title', 'year', 'subtitle'], defaultSort: 'id')]
public function list(Pagination $pagination, Sort $sort, #[MapFilter] BookFilter $filter = new BookFilter()): Page
{
    $query = $this->entityManager->createQueryBuilder()->select('e')->from(Book::class, 'e');
    $this->queryFilter->apply($query, $filter);

    return $this->queryPaginator->paginate($query, $pagination, $sort, BookView::class);
}
```

- Die Felder stammen aus der Entität. Der Bezeichner steht nur im Ausgabe-DTO, und die Doctrine-Spalte entscheidet, ob ein Feld erforderlich ist; ihre Länge ergibt einen `Length`-Constraint.
- Die Payload `UpdateBook` folgt den Regeln für [Teilaktualisierungen](../guides/partial-updates.md).
- Die Liste filtert auf Gleichheit und sortiert nach allen Spalten außer JSON-Spalten. Ändere die Operatoren mit `#[FilterBy]`.
- Assoziationen werden noch nicht generiert: Der Befehl listet die übersprungenen Eigenschaften auf.
- Entitäten mit einem zusammengesetzten Bezeichner oder mit einer Assoziation als Bezeichner werden abgelehnt.

:::caution
Die DTOs enthalten jede Eigenschaft der Entität. Entferne diejenigen, die Clients weder lesen noch schreiben dürfen, und schütze die Routen: Es wird keine Zugriffskontrolle generiert.
:::

### `--pagination=cursor`

Paginiert die Liste per Cursor statt nach Seitennummer (siehe [Cursor-Paginierung](../guides/collections.md#cursor-paginierung)):

```bash
php bin/console ostrel:make:crud Book --pagination=cursor
```

Die Liste erhält dann eine `CursorPagination`, gibt eine `CursorPage` zurück und ruft `paginateByCursor()` auf. Nullbare Felder sind nicht sortierbar: Zeilen, in denen ein sortiertes Feld `NULL` ist, würden übersprungen.

### `--api-version`

Stellt die Routen in einer [Version der API](../guides/versioning.md) bereit: Der Controller und die DTOs, die Routen deklarieren, erhalten `#[ApiVersion]`.

```bash
php bin/console ostrel:make:crud Book --api-version=2
```

### `--style=dto`

Deklariert die Routen auf den Eingabe-DTOs, mit einem Handler pro Route (siehe [Routen auf DTOs](../guides/dto-routes.md)):

```bash
php bin/console ostrel:make:crud Book --style=dto --path=/books
```

```
src/Controller/BookController.php          Read and delete, which have no input DTO
src/Dto/Book/CreateBook.php                #[Post] route
src/Dto/Book/ReplaceBook.php               #[Put] route
src/Dto/Book/UpdateBook.php                #[Patch] route
src/Dto/Book/BookView.php
src/Filter/BookFilter.php                  #[GetList] route
src/Handler/Book/CreateBookHandler.php
src/Handler/Book/ListBookHandler.php
src/Handler/Book/ReplaceBookHandler.php
src/Handler/Book/UpdateBookHandler.php
```

## `ostrel:make:dto`

```bash
php bin/console ostrel:make:dto Book\\CreateBook --from=Book
php bin/console ostrel:make:dto Book\\UpdateBook --type=partial --from=Book
php bin/console ostrel:make:dto Book\\BookView --type=output --from=Book
```

| Option | Bedeutung |
|---|---|
| `--type` | `input`, der Standard, mit den Constraints, die sich aus seinen Typen ergeben; `partial`, die Payload einer [`PATCH`-Anfrage](../guides/partial-updates.md); `output`, an Clients zurückgegeben |
| `--from` | Klasse, deren Eigenschaften kopiert werden, etwa eine Entität. Der Kurzname einer Entität wird akzeptiert. Ohne diese Option werden die Felder einzeln abgefragt |

Unterstützt werden Skalare, Arrays, Datumsangaben, Backed Enums und Symfony-UIDs. Die übrigen Eigenschaften werden übersprungen und aufgelistet.

## `ostrel:make:filter`

```bash
php bin/console ostrel:make:filter Book --from=Book
```

Schreibt `src/Filter/BookFilter.php`. Jede Eigenschaft ist optional, und die für Paginierung und Sortierung reservierten Namen werden abgelehnt.

## `ostrel:make:handler`

Schreibt den Handler eines vorhandenen Eingabe-DTOs oder Filters und deklariert seine Route auf dem DTO:

```bash
php bin/console ostrel:make:handler Book\\PublishBook --method=post --path=/books/{id}/publish
```

```php
#[Post('/books/{id}/publish', handler: PublishBookHandler::class, status: 201)]
final readonly class PublishBook
{
    // ...
}

final readonly class PublishBookHandler
{
    public function __invoke(string $id, #[MapRequestPayload] PublishBook $input): void
    {
        // TODO: use the input, and return an output DTO
    }
}
```

Die Route wird aus dem Namen des DTOs abgeleitet und lässt sich mit den Optionen ändern:

| DTO | Route | Handler |
|---|---|---|
| `Book\ReplaceBook` | `#[Put('/book/{id}')]` | `Book\ReplaceBookHandler` |
| `Book\UpdateBook` | `#[Patch('/book/{id}')]` | `Book\UpdateBookHandler` |
| `BookFilter` | `#[GetList('/book')]` | `Book\ListBookHandler` |
| Andere, etwa `Book\CreateBook` | `#[Post('/book', status: 201)]` | `Book\CreateBookHandler` |

| Option | Bedeutung |
|---|---|
| `--method` | `post`, `put`, `patch` oder `get-list` |
| `--path` | Pfad der Route |
| `--name` | Name des Handlers |

Dem DTO werden nur das Attribut und seine Imports hinzugefügt: Der Rest der Datei behält seine Formatierung.

## `ostrel:make:controller`

```bash
php bin/console ostrel:make:controller Author
php bin/console ostrel:make:controller Author --invokable
```

Schreibt einen Controller mit einer `#[Get]`-Route, die ein Beispiel-Array zurückgibt, das durch ein Ausgabe-DTO zu ersetzen ist. `--invokable` schreibt eine einzige Methode `__invoke()`.

## Nach dem Generieren

Der Code gehört deiner Anwendung: Ändere ihn nach Belieben. Er folgt späteren Ostrel-Versionen nicht: Das [Changelog][changelog] listet die Änderungen am generierten Code auf, die du bei Bedarf von Hand übernimmst.

Das Design ist in [ADR 0017](../../adr/0017-maker.md) beschrieben.

[maker-bundle]: https://symfony.com/bundles/SymfonyMakerBundle/current/index.html
[changelog]: https://github.com/Ostrel-php/ostrel/blob/main/CHANGELOG.md
