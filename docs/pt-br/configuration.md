---
title: Configuração
description: Todas as opções do bundle Ostrel, com o seu valor padrão.
source_blob: 1683590c5f55
---

O Ostrel é configurado sob a chave `ostrel`, geralmente em `config/packages/ostrel.yaml`. A recipe do Flex cria esse arquivo com todas as opções e o seu valor padrão. Cada opção é opcional: uma configuração vazia funciona.

Para listar as opções da versão instalada:

```bash
php bin/console config:dump-reference ostrel
```

## Referência completa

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

| Opção | Guia |
|---|---|
| `view` | [Respostas e formatos](guides/responses.md) |
| `errors` | [Erros](guides/errors.md) |
| `openapi` | [OpenAPI](guides/openapi.md) |
| `pagination`, `sorting` | [Coleções](guides/collections.md) |
| `versioning` | [Versões da API](guides/versioning.md) |

## Desativando uma funcionalidade

Três funcionalidades podem ser desativadas com a chave `enabled`, à moda do Symfony:

```yaml
ostrel:
    errors: false   # Shorthand for errors: { enabled: false }
```

| Funcionalidade | Quando desativada |
|---|---|
| `view` | Os controllers retornam a sua própria `Response`. Uma rota que usa `#[GetList]` ou o argumento `status` falha na compilação do container. |
| `errors` | Os erros são renderizados pelo Symfony ou pela sua aplicação. |
| `openapi` | Nenhum documento é gerado, e o comando `ostrel:openapi:dump` não existe. |

`openapi` precisa de `view`, já que o documento descreve as respostas dela: desativar apenas a camada de visão é recusado, com uma mensagem pedindo para desativar `openapi` também.

As outras funcionalidades não têm chave de ativação, porque não custam nada quando não são usadas:

- as rotas declaradas nos DTOs só são carregadas quando o recurso `ostrel.dto_routes` é importado;
- a paginação e a ordenação só atuam nas rotas `#[GetList]`.

## Verificações

A configuração é verificada na compilação do container, para que um erro apareça no `cache:clear`, nunca durante uma requisição:

- o parâmetro de página, o parâmetro de tamanho de página e o parâmetro de ordenação devem ter nomes diferentes;
- `items_per_page` não pode ultrapassar `max_items_per_page`;
- as entradas de `errors.paths` devem ser expressões regulares válidas;
- `openapi.path` deve começar com `/`.

Os motivos por trás dessas chaves de ativação estão no [ADR 0015](../adr/0015-feature-toggles-and-flex-recipe.md).
