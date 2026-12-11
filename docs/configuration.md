---
title: Configuration
description: Every option of the Ostrel bundle, with its default value.
---

Ostrel is configured under the `ostrel` key, usually in `config/packages/ostrel.yaml`. The Flex recipe creates this file with every option and its default value. Each option is optional: an empty configuration works.

To list the options of the installed version:

```bash
php bin/console config:dump-reference ostrel
```

## Full reference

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
| `view` | [Responses and formats](guides/responses.md) |
| `errors` | [Errors](guides/errors.md) |
| `openapi` | [OpenAPI](guides/openapi.md) |
| `pagination`, `sorting` | [Collections](guides/collections.md) |
| `versioning` | [API versions](guides/versioning.md) |

## Disabling a feature

Three features can be disabled with the `enabled` key, the Symfony way:

```yaml
ostrel:
    errors: false   # Shorthand for errors: { enabled: false }
```

| Feature | When disabled |
|---|---|
| `view` | Controllers return their own `Response`. A route using `#[GetList]` or the `status` argument fails when the container is compiled. |
| `errors` | Errors are rendered by Symfony, or by your application. |
| `openapi` | No document is generated, and the `ostrel:openapi:dump` command does not exist. |

`openapi` needs `view`, since the document describes its responses: disabling the view layer alone is rejected, with a message asking to disable `openapi` too.

The other features have no switch, because they cost nothing when unused:

- routes declared on DTOs are only loaded when the `ostrel.dto_routes` resource is imported;
- pagination and sorting only act on `#[GetList]` routes.

## Checks

The configuration is checked when the container is compiled, so that a mistake shows at `cache:clear`, never during a request:

- the page parameter, the page size parameter and the sort parameter must have different names;
- `items_per_page` cannot exceed `max_items_per_page`;
- the `errors.paths` entries must be valid regular expressions;
- `openapi.path` must start with `/`.

The reasons behind the switches are in [ADR 0015](adr/0015-feature-toggles-and-flex-recipe.md).
