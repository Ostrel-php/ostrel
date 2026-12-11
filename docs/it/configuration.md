---
title: Configurazione
description: Tutte le opzioni del bundle Ostrel, con il loro valore predefinito.
source_blob: 1683590c5f55
---

Ostrel si configura sotto la chiave `ostrel`, di solito in `config/packages/ostrel.yaml`. La recipe Flex crea questo file con tutte le opzioni e il loro valore predefinito. Ogni opzione è facoltativa: anche una configurazione vuota funziona.

Per elencare le opzioni della versione installata:

```bash
php bin/console config:dump-reference ostrel
```

## Riferimento completo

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

| Opzione | Guida |
|---|---|
| `view` | [Risposte e formati](guides/responses.md) |
| `errors` | [Errori](guides/errors.md) |
| `openapi` | [OpenAPI](guides/openapi.md) |
| `pagination`, `sorting` | [Collezioni](guides/collections.md) |
| `versioning` | [Versioni dell'API](guides/versioning.md) |

## Disattivare una funzionalità

Tre funzionalità possono essere disattivate con la chiave `enabled`, come di consueto in Symfony:

```yaml
ostrel:
    errors: false   # Shorthand for errors: { enabled: false }
```

| Funzionalità | Quando è disattivata |
|---|---|
| `view` | I controller restituiscono la propria `Response`. Una rotta che usa `#[GetList]` o l'argomento `status` fallisce alla compilazione del container. |
| `errors` | Gli errori vengono resi da Symfony, o dalla tua applicazione. |
| `openapi` | Nessun documento viene generato, e il comando `ostrel:openapi:dump` non esiste. |

`openapi` richiede `view`, poiché il documento descrive le sue risposte: disattivare solo il livello di vista viene rifiutato, con un messaggio che chiede di disattivare anche `openapi`.

Le altre funzionalità non hanno un interruttore, perché non costano nulla quando non vengono usate:

- le rotte dichiarate sui DTO vengono caricate solo quando la risorsa `ostrel.dto_routes` è importata;
- la paginazione e l'ordinamento agiscono solo sulle rotte `#[GetList]`.

## Verifiche

La configurazione viene verificata alla compilazione del container, così che un errore emerga durante `cache:clear`, mai durante una richiesta:

- il parametro della pagina, quello della dimensione della pagina e quello dell'ordinamento devono avere nomi diversi;
- `items_per_page` non può superare `max_items_per_page`;
- le voci di `errors.paths` devono essere espressioni regolari valide;
- `openapi.path` deve iniziare con `/`.

Le ragioni di questi interruttori sono nell'[ADR 0015](../adr/0015-feature-toggles-and-flex-recipe.md).
