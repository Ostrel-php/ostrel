---
title: Configuration
description: Toutes les options du bundle Ostrel, avec leur valeur par défaut.
source_blob: 1683590c5f55
---

Ostrel se configure sous la clé `ostrel`, généralement dans `config/packages/ostrel.yaml`. La recipe Flex crée ce fichier avec toutes les options et leur valeur par défaut. Chaque option est facultative : une configuration vide fonctionne.

Pour lister les options de la version installée :

```bash
php bin/console config:dump-reference ostrel
```

## Référence complète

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

| Option | Guide |
|---|---|
| `view` | [Réponses et formats](guides/responses.md) |
| `errors` | [Erreurs](guides/errors.md) |
| `openapi` | [OpenAPI](guides/openapi.md) |
| `pagination`, `sorting` | [Collections](guides/collections.md) |
| `versioning` | [Versions d'API](guides/versioning.md) |

## Désactiver une fonctionnalité

Trois fonctionnalités peuvent être désactivées avec la clé `enabled`, à la manière de Symfony :

```yaml
ostrel:
    errors: false   # Shorthand for errors: { enabled: false }
```

| Fonctionnalité | Une fois désactivée |
|---|---|
| `view` | Les controllers retournent leur propre `Response`. Une route qui utilise `#[GetList]` ou l'argument `status` échoue à la compilation du conteneur. |
| `errors` | Les erreurs sont rendues par Symfony, ou par votre application. |
| `openapi` | Aucun document n'est généré, et la commande `ostrel:openapi:dump` n'existe pas. |

`openapi` a besoin de `view`, puisque le document décrit ses réponses : désactiver uniquement la couche de vue est refusé, avec un message qui demande de désactiver aussi `openapi`.

Les autres fonctionnalités n'ont pas d'interrupteur, car elles ne coûtent rien quand elles ne servent pas :

- les routes déclarées sur les DTO ne sont chargées que si la ressource `ostrel.dto_routes` est importée ;
- la pagination et le tri n'agissent que sur les routes `#[GetList]`.

## Vérifications

La configuration est vérifiée à la compilation du conteneur, pour qu'une erreur apparaisse au `cache:clear`, jamais pendant une requête :

- le paramètre de page, le paramètre de taille de page et le paramètre de tri doivent avoir des noms différents ;
- `items_per_page` ne peut pas dépasser `max_items_per_page` ;
- les entrées de `errors.paths` doivent être des expressions régulières valides ;
- `openapi.path` doit commencer par `/`.

Les raisons de ces interrupteurs sont expliquées dans l'[ADR 0015](../adr/0015-feature-toggles-and-flex-recipe.md).
