---
title: Configuración
description: Todas las opciones del bundle de Ostrel, con su valor por defecto.
source_blob: 1683590c5f55
---

Ostrel se configura bajo la clave `ostrel`, normalmente en `config/packages/ostrel.yaml`. La recipe de Flex crea este archivo con todas las opciones y su valor por defecto. Cada opción es opcional: una configuración vacía funciona.

Para listar las opciones de la versión instalada:

```bash
php bin/console config:dump-reference ostrel
```

## Referencia completa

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

| Opción | Guía |
|---|---|
| `view` | [Respuestas y formatos](guides/responses.md) |
| `errors` | [Errores](guides/errors.md) |
| `openapi` | [OpenAPI](guides/openapi.md) |
| `pagination`, `sorting` | [Colecciones](guides/collections.md) |
| `versioning` | [Versiones de la API](guides/versioning.md) |

## Desactivar una funcionalidad

Tres funcionalidades se pueden desactivar con la clave `enabled`, al estilo de Symfony:

```yaml
ostrel:
    errors: false   # Shorthand for errors: { enabled: false }
```

| Funcionalidad | Cuando está desactivada |
|---|---|
| `view` | Los controladores devuelven su propia `Response`. Una ruta que usa `#[GetList]` o el argumento `status` falla al compilar el contenedor. |
| `errors` | Los errores los genera Symfony, o tu aplicación. |
| `openapi` | No se genera ningún documento, y el comando `ostrel:openapi:dump` no existe. |

`openapi` necesita `view`, ya que el documento describe sus respuestas: desactivar solo la capa de vista se rechaza, con un mensaje que pide desactivar también `openapi`.

Las demás funcionalidades no tienen interruptor, porque no cuestan nada si no se usan:

- las rutas declaradas en los DTO solo se cargan cuando se importa el recurso `ostrel.dto_routes`;
- la paginación y la ordenación solo actúan sobre las rutas `#[GetList]`.

## Comprobaciones

La configuración se comprueba al compilar el contenedor, para que un error aparezca en `cache:clear` y nunca durante una petición:

- el parámetro de página, el parámetro de tamaño de página y el parámetro de ordenación deben tener nombres distintos;
- `items_per_page` no puede superar `max_items_per_page`;
- las entradas de `errors.paths` deben ser expresiones regulares válidas;
- `openapi.path` debe empezar por `/`.

Los motivos de estos interruptores están en el [ADR 0015](../adr/0015-feature-toggles-and-flex-recipe.md).
