---
title: Attribute und Klassen
description: Alle Attribute von Ostrel mit ihren Argumenten sowie die Klassen, die ein Controller erhält oder zurückgibt.
source_blob: fb9e437aa234
---

## Routen-Attribute

`#[Get]`, `#[Post]`, `#[Put]`, `#[Patch]` und `#[Delete]` in `Ostrel\Attribute` deklarieren eine Route mit einer festen HTTP-Methode. Sie stehen auf einer Controller-Methode, auf einer Controller-Klasse für einen aufrufbaren Controller oder mit `handler` auf einem Eingabe-DTO. Sie sind wiederholbar.

Sie akzeptieren die Argumente des Symfony-Attributs [`#[Route]`][symfony-route], außer `methods`, und zusätzlich:

| Argument | Typ | Bedeutung |
|---|---|---|
| `status` | `?int` | Statuscode der Antwort. Siehe [Antworten und Formate](../guides/responses.md#statuscode) |
| `handler` | `?class-string` | Aufrufbare Klasse, die eine auf einem DTO deklarierte Route verarbeitet. Nur auf einer Klasse erlaubt. Siehe [Routen auf DTOs](../guides/dto-routes.md) |

Die Symfony-Argumente: `path`, `name`, `requirements`, `options`, `defaults`, `host`, `schemes`, `condition`, `priority`, `locale`, `format`, `utf8`, `stateless`, `firewall`, `env` und `alias`.

## `#[GetList]`

Eine `GET`-Route, die eine Collection zurückgibt. Sie akzeptiert die Argumente der Routen-Attribute und zusätzlich:

| Argument | Typ | Standard | Bedeutung |
|---|---|---|---|
| `pagination` | `bool\|'cursor'` | `true` | `true` für Seitennummern, `'cursor'` für Cursor, `false` für keine |
| `itemsPerPage` | `?int` | `ostrel.pagination.items_per_page` | Seitengröße, wenn der Client keine angibt |
| `sortable` | `list<string>` | `[]` | Felder, nach denen der Client sortieren darf |
| `defaultSort` | `?string` | `null` | Sortierreihenfolge, wenn der Client keine angibt, etwa `-year,title`. Nur sortierbare Felder |

Ein ungültiger Wert, etwa eine Seitengröße unter 1 oder eine Standardsortierung nach einem nicht sortierbaren Feld, wird beim Lesen des Attributs abgelehnt. Siehe [Collections](../guides/collections.md).

## `#[MapFilter]`

Auf dem Filter-Argument einer Collection-Route. Das Symfony-Attribut `#[MapQueryString]`, mit denselben Argumenten, nur dass `validationFailedStatusCode` standardmäßig `400` statt `404` ist.

| Argument | Typ | Standard |
|---|---|---|
| `serializationContext` | `array` | `[]` |
| `validationGroups` | `string\|GroupSequence\|Closure\|array\|null` | `null` |
| `resolver` | `class-string` | `RequestPayloadValueResolver::class` |
| `validationFailedStatusCode` | `int` | `400` |
| `key` | `?string` | `null` |
| `mapWhenEmpty` | `bool` | `false` |

## `#[Problem]`

Deklariert auf einer Exception-Klasse deren Problemtyp nach [RFC 9457][rfc9457]. Wird von Unterklassen geerbt.

| Argument | Typ | Standard | Bedeutung |
|---|---|---|---|
| `type` | `?string` | `about:blank` | URI, die den Problemtyp identifiziert |
| `title` | `?string` | Die Reason Phrase des Status | Kurze Zusammenfassung des Problemtyps |
| `status` | `?int` | Der Status der Exception | Statuscode; `framework.exceptions` hat Vorrang |

Die Meldung der Exception wird zu `detail`, und ihre öffentlichen Eigenschaften werden zu Erweiterungs-Membern, außer `instance`. Siehe [Fehler](../guides/errors.md).

## `#[ApiDoc]`

Ergänzt auf einer Controller-Methode, einer Controller-Klasse oder einem DTO, das Routen deklariert, die OpenAPI-Beschreibung. Die Methode hat Vorrang vor der Klasse.

| Argument | Typ | Standard |
|---|---|---|
| `summary` | `?string` | Der erste Absatz des PHPDoc |
| `description` | `?string` | Die folgenden Absätze des PHPDoc |
| `tags` | `?list<string>` | Der Kurzname des Controllers oder DTOs |
| `deprecated` | `?bool` | Das Tag `@deprecated` des PHPDoc |
| `problems` | `list<class-string<Throwable>>` | `[]` |

Siehe [OpenAPI](../guides/openapi.md).

## `#[ApiVersion]`

Stellt auf einer Controller-Klasse, einer Controller-Methode oder einem DTO, das Routen deklariert, die Routen in einer oder mehreren Versionen der API bereit, unter dem Präfix jeder Version. Die Methode hat Vorrang vor der Klasse.

| Argument | Typ | Bedeutung |
|---|---|---|
| `...$versions` | `string` | Eine oder mehrere Versionen, bestehend aus Buchstaben, Ziffern, `.`, `_` und `-` |

Siehe [API-Versionen](../guides/versioning.md).

## `#[FilterBy]`

In `Ostrel\Bridge\Doctrine`. Teilt `QueryFilter` auf einer Eigenschaft eines Filter-DTOs mit, wie sie zu vergleichen ist.

| Argument | Typ | Standard | Bedeutung |
|---|---|---|---|
| `operator` | `FilterOperator` | `FilterOperator::Equal` | `Equal`, `GreaterThan`, `GreaterThanOrEqual`, `LessThan`, `LessThanOrEqual`, `Contains`, `StartsWith` |
| `field` | `?string` | Der Name der Eigenschaft | Feld der Wurzelentität oder DQL-Pfad wie `a.name` |
| `apply` | `bool` | `true` | `false` überlässt die Eigenschaft der Anwendung |

Siehe [Listen mit der Bridge](../doctrine/lists.md).

## Argumente des Controllers

| Klasse | Verfügbar auf | Inhalt |
|---|---|---|
| `Ostrel\Pagination\Pagination` | Nach Seitennummer paginierten `#[GetList]`-Routen | `page`, `itemsPerPage`, `offset()`, `limit()` |
| `Ostrel\Pagination\CursorPagination` | `#[GetList]`-Routen mit `pagination: 'cursor'` | `cursor`, `null` für die erste Seite, und `itemsPerPage` |
| `Ostrel\Sorting\Sort` | `#[GetList]`-Routen mit `sortable`-Feldern | Eine Liste von `SortField`, jeweils mit einem `field` und einer `\SortDirection`; `direction($field)`, `isEmpty()` |

Eines davon auf einer anderen Route anzufordern ist ein Fehler.

## Ergebnisse

`Ostrel\Pagination\Page`, von paginierten `#[GetList]`-Routen zurückgegeben:

| Member | Bedeutung |
|---|---|
| `new Page($items, $pagination, $totalItems = null)` | Eine Seite, mit oder ohne Gesamtzahl |
| `Page::fromArray($items, $pagination)` | Zerteilt eine im Speicher gehaltene Liste |
| `withItems($items)` | Dieselbe Seite mit anderen Einträgen, etwa Ausgabe-DTOs |
| `items`, `pagination`, `totalItems` | Die Einträge, die Paginierung und die Gesamtzahl |
| `totalPages()`, `hasPrevious()`, `hasNext()` | Aus den obigen Werten berechnet |

`Page` ist generisch: `@return Page<BookView>` teilt OpenAPI den Typ der Einträge mit.

`Ostrel\Pagination\CursorPage`, von Routen mit `pagination: 'cursor'` zurückgegeben, ist ebenfalls generisch:

| Member | Bedeutung |
|---|---|
| `new CursorPage($items, $pagination, $next = null, $previous = null)` | Eine Seite, mit den Cursorn der nächsten und der vorherigen Seite |
| `withItems($items)` | Dieselbe Seite mit anderen Einträgen, etwa Ausgabe-DTOs |
| `items`, `pagination`, `next`, `previous` | Die Einträge, die Paginierung und die Cursor, jeweils `null`, wenn es keine solche Seite gibt |

## Services

| Service | Verwendung |
|---|---|
| `Ostrel\Bridge\Doctrine\QueryFilter` | `apply(QueryBuilder $query, object $filter)`: fügt die Bedingungen eines Filter-DTOs hinzu |
| `Ostrel\Bridge\Doctrine\QueryPaginator` | `paginate(QueryBuilder $query, Pagination $pagination, ...)`: sortiert, paginiert und mappt eine Abfrage. `paginateByCursor(QueryBuilder $query, CursorPagination $pagination, ...)` tut dasselbe mit einem Cursor |
| `Ostrel\OpenApi\OpenApiProcessorInterface` | Von deinen Services implementiert, um das OpenAPI-Dokument zu ändern |
| `Ostrel\Security\UnauthorizedHandler` | Entry Point und Failure Handler einer Firewall von Symfony Security, der `401` als Probleme beantwortet. Als `ostrel.security.unauthorized_handler` registriert, wenn `symfony/security-http` installiert ist, siehe [Authentifizierung](../cookbook/authentication.md) |

`Ostrel\Security\UnauthorizedException`, das `401`-Problem, das er wirft, kann in `#[ApiDoc(problems: [...])]` aufgeführt werden.

## Befehle

| Befehl | Verwendung |
|---|---|
| `ostrel:openapi:dump` | Schreibt das OpenAPI-Dokument. Optionen: `--format=json\|yaml`, `--output=<file>`, `--api-version=<version>` |
| `ostrel:make:*` | Generieren Code, siehe [Maker-Befehle](../tools/maker.md) |

## Kompatibilität

Die Attribute, Klassen und Services dieser Seite, `Ostrel\OstrelBundle`, die [Konfigurationsschlüssel](../configuration.md) und die Befehle bilden die öffentliche API von Ostrel. Dazu gehört auch das HTTP-Verhalten: Query-Parameter, Hülle der Collections, `Link`-Header, Statuscodes und Felder der Problem-Antworten.

Ab Version 1.0 bricht eine Minor-Version die öffentliche API nie. Eine Funktion wird nur in einer Major-Version entfernt, nach einer Minor-Version, in der sie eine Deprecation auslöst. Vor 1.0 kann eine Minor-Version sie noch brechen: Das Changelog beschreibt dann, was zu ändern ist.

Alle anderen Klassen sind mit `@internal` markiert, und PHPStan meldet ihre Verwendung in deinem Code. Nicht abgedeckt sind: der vom Maker geschriebene Code, der deiner Anwendung gehört, der Inhalt des OpenAPI-Dokuments, das Profiler-Panel und die Fehlermeldungen.

Die Richtlinie ist in [ADR 0021](../../adr/0021-public-api-and-compatibility.md) beschrieben.

[symfony-route]: https://symfony.com/doc/current/routing.html
[rfc9457]: https://www.rfc-editor.org/rfc/rfc9457
