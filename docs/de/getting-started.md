---
title: Erste Schritte
description: Ostrel installieren und eine erste API erstellen.
source_blob: b883c1bb1c90
---

Diese Seite installiert Ostrel in einer Symfony-Anwendung und generiert anschließend die API einer Doctrine-Entität.

## Voraussetzungen

- PHP 8.4.28 oder höher im 8.4-Zweig, 8.5.13 oder höher im 8.5-Zweig oder PHP 8.6
- Symfony 8.2
- Doctrine ORM 3.7 oder höher, nur um eine CRUD-API zu generieren und die Doctrine-Bridge zu nutzen

## Installation

Ostrel hat ein eigenes Recipe-Repository für [Symfony Flex][flex]. Deklariere es einmalig in der `composer.json` deiner Anwendung:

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

Installiere anschließend das Paket:

```bash
composer require ostrel-php/ostrel
```

Das Recipe registriert das Bundle und legt `config/packages/ostrel.yaml` und `config/routes/ostrel.yaml` an.

### Ohne Flex

Registriere `Ostrel\OstrelBundle` in `config/bundles.php` und importiere die auf DTOs[^dto] deklarierten Routen:

```yaml
# config/routes/ostrel.yaml
ostrel_dto_routes:
    resource: ostrel.dto_routes
```

## Eine erste API

Installiere Doctrine und das MakerBundle und lege dann eine Entität an:

```bash
composer require symfony/orm-pack
composer require --dev symfony/maker-bundle

php bin/console make:entity Book
```

Generiere ihre API:

```bash
php bin/console ostrel:make:crud Book --path=/books
```

Der Befehl erzeugt einen Controller, die DTOs und den Filter der Liste:

| Datei | Rolle |
|---|---|
| `src/Controller/BookController.php` | Die sechs Operationen |
| `src/Dto/Book/CreateBook.php`, `ReplaceBook.php`, `UpdateBook.php` | Was Clients senden |
| `src/Dto/Book/BookView.php` | Was Clients erhalten |
| `src/Filter/BookFilter.php` | Die Filter der Liste |

Sobald die Datenbank angelegt ist, ist die API einsatzbereit:

| Anfrage | Operation |
|---|---|
| `GET /books?sort=-id&page=2` | Auflisten, gefiltert, sortiert und paginiert |
| `GET /books/1` | Lesen |
| `POST /books` | Erstellen |
| `PUT /books/1` | Ersetzen |
| `PATCH /books/1` | Einige Felder ändern |
| `DELETE /books/1` | Löschen |

:::caution
Die generierten DTOs enthalten jede Eigenschaft der Entität. Entferne diejenigen, die Clients weder lesen noch schreiben dürfen, und schütze die Routen: Es wird keine Zugriffskontrolle generiert.
:::

Der Code gehört deiner Anwendung: Ändere ihn nach Belieben. Die Gründe für diese Entscheidung stehen in den [Designdokumenten](../architecture.md).

## Nächste Schritte

- [Routen und Controller](guides/routing.md): Schreibe die Routen selbst.
- [Collections](guides/collections.md): Paginierung, Sortierung und Filter.
- [Listen mit der Bridge](doctrine/lists.md): Ändere die Filter der generierten Liste.
- [Konfiguration](configuration.md): alle Optionen des Bundles.

[^dto]: Data Transfer Object: ein einfaches Objekt, das Daten zwischen HTTP und der Anwendung transportiert.

[flex]: https://symfony.com/doc/current/setup/flex.html
