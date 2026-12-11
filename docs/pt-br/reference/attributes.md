---
title: Atributos e classes
description: Todos os atributos do Ostrel, com os seus argumentos, e as classes que um controller recebe ou retorna.
source_blob: fb9e437aa234
---

## Atributos de rota

`#[Get]`, `#[Post]`, `#[Put]`, `#[Patch]` e `#[Delete]`, em `Ostrel\Attribute`, declaram uma rota com um método HTTP fixo. Eles vão em um método de controller, em uma classe de controller para um controller invocável, ou em um DTO de entrada com `handler`. São repetíveis.

Eles aceitam os argumentos do atributo [`#[Route]`][symfony-route] do Symfony, exceto `methods`, além de:

| Argumento | Tipo | Significado |
|---|---|---|
| `status` | `?int` | Código de status da resposta. Veja [Respostas e formatos](../guides/responses.md#código-de-status) |
| `handler` | `?class-string` | Classe invocável que trata uma rota declarada em um DTO. Permitido apenas em uma classe. Veja [Rotas em DTOs](../guides/dto-routes.md) |

Os argumentos do Symfony: `path`, `name`, `requirements`, `options`, `defaults`, `host`, `schemes`, `condition`, `priority`, `locale`, `format`, `utf8`, `stateless`, `firewall`, `env` e `alias`.

## `#[GetList]`

Uma rota `GET` que retorna uma coleção. Aceita os argumentos dos atributos de rota, além de:

| Argumento | Tipo | Padrão | Significado |
|---|---|---|---|
| `pagination` | `bool\|'cursor'` | `true` | `true` para números de página, `'cursor'` para cursores, `false` para nenhuma |
| `itemsPerPage` | `?int` | `ostrel.pagination.items_per_page` | Tamanho de página quando o cliente não informa nenhum |
| `sortable` | `list<string>` | `[]` | Campos pelos quais o cliente pode ordenar |
| `defaultSort` | `?string` | `null` | Ordenação quando o cliente não informa nenhuma, como `-year,title`. Apenas campos ordenáveis |

Um valor inválido, como um tamanho de página menor que 1 ou uma ordenação padrão por um campo não ordenável, é recusado quando o atributo é lido. Veja [Coleções](../guides/collections.md).

## `#[MapFilter]`

No argumento de filtro de uma rota de coleção. É o `#[MapQueryString]` do Symfony, com os mesmos argumentos, exceto que `validationFailedStatusCode` tem `400` como padrão em vez de `404`.

| Argumento | Tipo | Padrão |
|---|---|---|
| `serializationContext` | `array` | `[]` |
| `validationGroups` | `string\|GroupSequence\|Closure\|array\|null` | `null` |
| `resolver` | `class-string` | `RequestPayloadValueResolver::class` |
| `validationFailedStatusCode` | `int` | `400` |
| `key` | `?string` | `null` |
| `mapWhenEmpty` | `bool` | `false` |

## `#[Problem]`

Em uma classe de exceção, declara o seu tipo de problema da [RFC 9457][rfc9457]. Herdado pelas subclasses.

| Argumento | Tipo | Padrão | Significado |
|---|---|---|---|
| `type` | `?string` | `about:blank` | URI que identifica o tipo de problema |
| `title` | `?string` | A frase de motivo do status | Resumo curto do tipo de problema |
| `status` | `?int` | O status da exceção | Código de status; `framework.exceptions` tem precedência |

A mensagem da exceção se torna `detail`, e as suas propriedades públicas se tornam membros de extensão, exceto `instance`. Veja [Erros](../guides/errors.md).

## `#[ApiDoc]`

Em um método de controller, em uma classe de controller ou em um DTO que declara rotas, completa a descrição OpenAPI. O método tem precedência sobre a classe.

| Argumento | Tipo | Padrão |
|---|---|---|
| `summary` | `?string` | O primeiro parágrafo do PHPDoc |
| `description` | `?string` | Os parágrafos seguintes do PHPDoc |
| `tags` | `?list<string>` | O nome curto do controller ou do DTO |
| `deprecated` | `?bool` | A tag `@deprecated` do PHPDoc |
| `problems` | `list<class-string<Throwable>>` | `[]` |

Veja [OpenAPI](../guides/openapi.md).

## `#[ApiVersion]`

Em uma classe de controller, em um método de controller ou em um DTO que declara rotas, serve as rotas em uma ou mais versões da API, sob o prefixo de cada versão. O método tem precedência sobre a classe.

| Argumento | Tipo | Significado |
|---|---|---|
| `...$versions` | `string` | Uma ou mais versões, compostas de letras, dígitos, `.`, `_` e `-` |

Veja [Versões da API](../guides/versioning.md).

## `#[FilterBy]`

Em `Ostrel\Bridge\Doctrine`. Em uma propriedade de um DTO de filtro, indica ao `QueryFilter` como compará-la.

| Argumento | Tipo | Padrão | Significado |
|---|---|---|---|
| `operator` | `FilterOperator` | `FilterOperator::Equal` | `Equal`, `GreaterThan`, `GreaterThanOrEqual`, `LessThan`, `LessThanOrEqual`, `Contains`, `StartsWith` |
| `field` | `?string` | O nome da propriedade | Campo da entidade raiz, ou caminho DQL como `a.name` |
| `apply` | `bool` | `true` | `false` deixa a propriedade a cargo da aplicação |

Veja [Listas com o bridge](../doctrine/lists.md).

## Argumentos do controller

| Classe | Disponível em | Conteúdo |
|---|---|---|
| `Ostrel\Pagination\Pagination` | Rotas `#[GetList]` paginadas por número de página | `page`, `itemsPerPage`, `offset()`, `limit()` |
| `Ostrel\Pagination\CursorPagination` | Rotas `#[GetList]` com `pagination: 'cursor'` | `cursor`, `null` para a primeira página, e `itemsPerPage` |
| `Ostrel\Sorting\Sort` | Rotas `#[GetList]` com campos `sortable` | Uma lista de `SortField`, cada um com um `field` e uma `\SortDirection`; `direction($field)`, `isEmpty()` |

Pedir um deles em outra rota é um erro.

## Resultados

`Ostrel\Pagination\Page`, retornada pelas rotas `#[GetList]` paginadas:

| Membro | Significado |
|---|---|
| `new Page($items, $pagination, $totalItems = null)` | Uma página, com ou sem total |
| `Page::fromArray($items, $pagination)` | Fatia uma lista mantida em memória |
| `withItems($items)` | A mesma página com outros itens, como DTOs de saída |
| `items`, `pagination`, `totalItems` | Os itens, a paginação e o total |
| `totalPages()`, `hasPrevious()`, `hasNext()` | Calculados a partir dos anteriores |

`Page` é genérica: `@return Page<BookView>` informa o tipo dos itens ao OpenAPI.

`Ostrel\Pagination\CursorPage`, retornada pelas rotas com `pagination: 'cursor'`, também é genérica:

| Membro | Significado |
|---|---|
| `new CursorPage($items, $pagination, $next = null, $previous = null)` | Uma página, com os cursores das páginas seguinte e anterior |
| `withItems($items)` | A mesma página com outros itens, como DTOs de saída |
| `items`, `pagination`, `next`, `previous` | Os itens, a paginação e os cursores, `null` quando essa página não existe |

## Serviços

| Serviço | Uso |
|---|---|
| `Ostrel\Bridge\Doctrine\QueryFilter` | `apply(QueryBuilder $query, object $filter)`: adiciona as condições de um DTO de filtro |
| `Ostrel\Bridge\Doctrine\QueryPaginator` | `paginate(QueryBuilder $query, Pagination $pagination, ...)`: ordena, pagina e mapeia uma consulta. `paginateByCursor(QueryBuilder $query, CursorPagination $pagination, ...)` faz o mesmo com um cursor |
| `Ostrel\OpenApi\OpenApiProcessorInterface` | Implementada pelos seus serviços para alterar o documento OpenAPI |
| `Ostrel\Security\UnauthorizedHandler` | Entry point e failure handler de um firewall do Symfony Security, que responde `401` como problemas. Registrado como `ostrel.security.unauthorized_handler` quando `symfony/security-http` está instalado, veja [Autenticação](../cookbook/authentication.md) |

`Ostrel\Security\UnauthorizedException`, o problema `401` que ele lança, pode ser listada em `#[ApiDoc(problems: [...])]`.

## Comandos

| Comando | Uso |
|---|---|
| `ostrel:openapi:dump` | Escreve o documento OpenAPI. Opções: `--format=json\|yaml`, `--output=<file>`, `--api-version=<version>` |
| `ostrel:make:*` | Geram código, veja [Comandos maker](../tools/maker.md) |

## Compatibilidade

Os atributos, classes e serviços desta página, `Ostrel\OstrelBundle`, as chaves de [configuração](../configuration.md) e os comandos formam a API pública do Ostrel. O comportamento HTTP também faz parte dela: parâmetros de consulta, envelope das coleções, cabeçalhos `Link`, códigos de status e membros das respostas de problema.

A partir da versão 1.0, uma versão menor nunca quebra a API pública. Uma funcionalidade só é removida em uma versão maior, depois de uma versão menor em que ela dispara uma depreciação. Antes da 1.0, uma versão menor ainda pode quebrá-la: o changelog indica então o que mudar.

Todas as outras classes são marcadas com `@internal`, e o PHPStan aponta o seu uso no seu código. Não estão cobertos: o código escrito pelo maker, que pertence à sua aplicação, o conteúdo do documento OpenAPI, o painel do profiler e as mensagens de erro.

A política está descrita no [ADR 0021](../../adr/0021-public-api-and-compatibility.md).

[symfony-route]: https://symfony.com/doc/current/routing.html
[rfc9457]: https://www.rfc-editor.org/rfc/rfc9457
