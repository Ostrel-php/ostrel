---
title: Konfiguration
description: Alle Optionen des Ostrel-Bundles mit ihrem Standardwert.
source_blob: 1683590c5f55
---

Ostrel wird unter dem Schlüssel `ostrel` konfiguriert, üblicherweise in `config/packages/ostrel.yaml`. Das Flex-Recipe legt diese Datei mit allen Optionen und ihrem Standardwert an. Jede Option ist optional: Eine leere Konfiguration funktioniert.

So listest du die Optionen der installierten Version auf:

```bash
php bin/console config:dump-reference ostrel
```

## Vollständige Referenz

```yaml
ostrel:
    # Implicit serialization, content negotiation and "status" argument of the Ostrel routes
    view:
        enabled: true
        # Response formats negotiated from the Accept header, by order of preference
        formats: [json, xml]

    # RFC 9457 problem details, #[Problem] and correlation identifier
    errors:
        enabled: true
        # Regular expressions matched against the request path to restrict problem responses.
        # Every request when empty
        paths: []
        # Correlation identifier in the "instance" member: uuid or none
        instance: uuid

    # OpenAPI document generated at cache warmup
    openapi:
        enabled: true
        # Path serving the document, such as /openapi.json. Not served when null
        path: null
        info:
            title: API
            version: 1.0.0
            description: null

    pagination:
        # Page size when neither the client nor the route asks for one
        items_per_page: 30
        # Largest page size a client may ask for; false removes the limit
        max_items_per_page: 500
        # Query parameters of the page number, the page size and the cursor
        page_parameter: page
        items_per_page_parameter: itemsPerPage
        cursor_parameter: cursor

    sorting:
        # Query parameter of the sort order, such as "-publishedAt,title"
        parameter: sort

    versioning:
        # Path prefix of the routes of a version, enabled by #[ApiVersion]
        prefix: /v{version}
        # Deprecated versions, with the date of the deprecation, and optionally a sunset date and a link
        deprecated: {}
```

| Option | Anleitung |
|---|---|
| `view` | [Antworten und Formate](guides/responses.md) |
| `errors` | [Fehler](guides/errors.md) |
| `openapi` | [OpenAPI](guides/openapi.md) |
| `pagination`, `sorting` | [Collections](guides/collections.md) |
| `versioning` | [API-Versionen](guides/versioning.md) |

## Eine Funktion deaktivieren

Drei Funktionen lassen sich auf Symfony-Art mit dem Schlüssel `enabled` deaktivieren:

```yaml
ostrel:
    errors: false   # Shorthand for errors: { enabled: false }
```

| Funktion | Wenn deaktiviert |
|---|---|
| `view` | Controller geben ihre eigene `Response` zurück. Eine Route, die `#[GetList]` oder das Argument `status` verwendet, schlägt beim Kompilieren des Containers fehl. |
| `errors` | Fehler werden von Symfony oder von deiner Anwendung dargestellt. |
| `openapi` | Es wird kein Dokument generiert, und der Befehl `ostrel:openapi:dump` existiert nicht. |

`openapi` benötigt `view`, da das Dokument dessen Antworten beschreibt: Wird nur die View-Schicht deaktiviert, wird dies abgelehnt, mit einer Meldung, die dazu auffordert, auch `openapi` zu deaktivieren.

Die übrigen Funktionen haben keinen Schalter, weil sie nichts kosten, solange sie nicht genutzt werden:

- auf DTOs deklarierte Routen werden nur geladen, wenn die Ressource `ostrel.dto_routes` importiert wird;
- Paginierung und Sortierung wirken nur auf `#[GetList]`-Routen.

## Prüfungen

Die Konfiguration wird beim Kompilieren des Containers geprüft, sodass ein Fehler bei `cache:clear` auffällt und nie während einer Anfrage:

- der Seitenparameter, der Parameter für die Seitengröße und der Sortierparameter müssen unterschiedliche Namen haben;
- `items_per_page` darf `max_items_per_page` nicht überschreiten;
- die Einträge von `errors.paths` müssen gültige reguläre Ausdrücke sein;
- `openapi.path` muss mit `/` beginnen.

Die Gründe für die Schalter stehen in [ADR 0015](../adr/0015-feature-toggles-and-flex-recipe.md).
