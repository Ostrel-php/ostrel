---
title: OpenAPI
description: O documento OpenAPI 3.1 da sua API, gerado a partir do código.
source_blob: 1ff7a87df3b3
---

O Ostrel gera o documento [OpenAPI 3.1][openapi] da sua API a partir do que o código já declara: rotas, payloads, DTOs de saída, restrições de validação, coleções e problemas. Nenhum atributo OpenAPI é necessário.

## Obtendo o documento

O documento é construído durante o aquecimento do cache, nunca durante uma requisição. No modo debug, ele é reconstruído quando uma rota ou uma classe descrita muda.

Escreva-o na saída padrão ou em um arquivo, para a CI, exportações e geração de clientes:

```bash
php bin/console ostrel:openapi:dump
php bin/console ostrel:openapi:dump --output=openapi.json
php bin/console ostrel:openapi:dump --format=yaml   # Needs symfony/yaml
```

Sirva-o via HTTP definindo o seu caminho:

```yaml
# config/packages/ostrel.yaml
ostrel:
    openapi:
        path: /openapi.json
        info:
            title: Library API
            version: 1.2.0
            description: Books and authors.
```

O caminho não é definido por padrão, para que a superfície da API não seja publicada por acidente. O documento é servido em JSON, por uma rota do recurso `ostrel.dto_routes` que toda aplicação Ostrel importa. O Symfony Security se aplica a ela como a qualquer rota: proteja-a com `access_control`.

```yaml
# config/packages/security.yaml
security:
    access_control:
        - { path: ^/openapi\.json$, roles: ROLE_ADMIN }
```

Nenhuma interface de documentação vem incluída: qualquer visualizador OpenAPI consegue ler o documento.

Com [versões da API](versioning.md), cada versão tem o seu próprio documento, servido sob o prefixo da versão (`/v2/openapi.json`) e escrito com `--api-version=2`.

## O que é descrito

Apenas as rotas declaradas com um atributo do Ostrel são descritas: um `#[Route]` do Symfony não diz o suficiente sobre as suas respostas. Um processor pode adicionar outras (veja abaixo).

| Origem | Descrição |
|---|---|
| Rota | Caminho, método e parâmetros do caminho; os `requirements` dos parâmetros string se tornam um `pattern` |
| `#[MapRequestPayload]`, ou o DTO que declara a rota | Corpo da requisição |
| `#[MapUploadedFile]` | Um corpo de requisição `multipart/form-data`, uma propriedade binária por arquivo; os `mimeTypes` de uma restrição `File` informam o seu tipo de conteúdo |
| Tipo de retorno, ou o alvo de `#[Serialize(map: ...)]` | Corpo da resposta, com o status da rota |
| `#[GetList]` | O envelope da coleção, os parâmetros de paginação (número de página ou cursor) com os seus limites, o parâmetro `sort` com os valores aceitos |
| `#[MapFilter]`, `#[MapQueryString]` | Um parâmetro da query string por propriedade, `price[gte]` para as propriedades aninhadas |
| Restrições de validação | Palavras-chave do JSON Schema: `minLength`, `maximum`, `enum`, `format`... |
| Problemas | Os erros com que cada operação pode responder, veja abaixo |

Todos os formatos ativados, `application/json` e `application/xml`, compartilham os mesmos schemas.

Os tipos genéricos escritos em PHPDoc também são lidos: `@return Page<BookView>` descreve os itens de uma página, `@var list<string>` um array de strings.

### Restrições de validação

As restrições do Symfony de um DTO se tornam palavras-chave do JSON Schema. Por exemplo:

```php
final readonly class CreateBook
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 200)]
        public string $title,
        #[Assert\Range(min: 1450, max: 2100)]
        public ?int $year = null,
    ) {
    }
}
```

`title` é obrigatório, com `minLength: 1` e `maxLength: 200`; `year` recebe `minimum: 1450` e `maximum: 2100`. As restrições sem equivalente no JSON Schema, como `Callback`, `Expression` ou as suas próprias, são deixadas de fora: o documento pode ser menos rigoroso que a validação, nunca mais rigoroso. O [ADR 0014](../../adr/0014-openapi.md) lista todas as restrições traduzidas.

### Problemas

O schema `Problem` é compartilhado, em `application/problem+json` e `application/problem+xml`. Cada operação lista os problemas que pode produzir:

- `400` para um filtro, uma ordenação ou uma página inválidos;
- `400`, `415` e `422` para um corpo de requisição malformado, em um formato não suportado ou inválido;
- `406` quando o formato é negociado;
- as exceções declaradas com `#[ApiDoc(problems: [...])]`, veja abaixo.

Uma exceção com um tipo [`#[Problem]`](errors.md) recebe o seu próprio schema, que estende `Problem` com o seu `type`, o seu `title` e as suas propriedades públicas.

## Descrições

O resumo e a descrição de uma operação vêm do PHPDoc do método do controller, ou do DTO que declara a rota: o primeiro parágrafo é o resumo, os seguintes formam a descrição. Os parâmetros do caminho são descritos pelas tags `@param` do método, as propriedades pelo seu próprio PHPDoc, e `@deprecated` marca a operação como obsoleta.

```php
/**
 * Read a book.
 *
 * The book is returned with its author.
 *
 * @param int $id Identifier of the book
 */
#[Get('/books/{id}')]
public function show(int $id): BookView
```

As operações são agrupadas por tag: o nome curto do controller, ou do DTO, sem o sufixo `Controller` (`Book` para `BookController`).

## `#[ApiDoc]`

`#[ApiDoc]` completa o que o código não consegue expressar. Ele vai em um método de controller, em uma classe de controller, para todas as suas operações, ou em um DTO que declara rotas; o método tem precedência sobre a classe.

```php
use Ostrel\Attribute\ApiDoc;

#[ApiDoc(summary: 'Read a book', tags: ['Catalog'], problems: [BookNotFound::class])]
#[Get('/books/{id}')]
public function show(int $id): BookView
```

| Argumento | Significado | Padrão |
|---|---|---|
| `summary` | Resumo curto | O primeiro parágrafo do PHPDoc |
| `description` | Descrição mais longa | Os parágrafos seguintes do PHPDoc |
| `tags` | Tags que agrupam a operação | O nome curto do controller ou do DTO |
| `deprecated` | Se a operação está obsoleta | A tag `@deprecated` do PHPDoc |
| `problems` | Exceções com que a operação pode responder | Nenhuma |
| `hidden` | Se a operação é deixada de fora do documento, como uma rota interna ou de administração | `false` |

O status de uma exceção declarada vem de `framework.exceptions`, depois do seu `#[Problem]`, depois da própria exceção quando ela é uma exceção HTTP construída sem argumentos, como `NotFoundHttpException`; `500` quando ela não é uma exceção HTTP. As exceções do Symfony construídas com argumentos, `UnauthorizedHttpException` e `MethodNotAllowedHttpException`, também são conhecidas. Outra exceção HTTP que recebe o seu status no construtor interrompe a construção do documento: declare o seu status com `#[Problem(status: ...)]`.

O documento descreve uma operação por caminho e método. Duas rotas que compartilham ambos, e que diferem apenas pelo host ou pela condição, interrompem a construção do documento: deixe uma de fora com `#[ApiDoc(hidden: true)]`.

## Processors

Para o que o Ostrel não tem como saber, como esquemas de segurança, servidores ou exemplos, um serviço que implementa `OpenApiProcessorInterface` recebe o documento e o retorna alterado:

```php
namespace App\OpenApi;

use Ostrel\OpenApi\OpenApiProcessorInterface;

final class SecurityProcessor implements OpenApiProcessorInterface
{
    public function process(array $document): array
    {
        $document['components']['securitySchemes']['bearer'] = ['type' => 'http', 'scheme' => 'bearer'];
        $document['security'] = [['bearer' => []]];

        return $document;
    }
}
```

Os processors são autoconfigurados e executados em ordem decrescente de prioridade da sua tag `ostrel.openapi.processor`. Eles são executados quando o documento é construído, não a cada requisição. No array que recebem, os objetos JSON vazios são instâncias de `\stdClass`.

## Verificando o documento na CI

Gerar o documento na CI e compará-lo com a versão anterior mostra cada mudança do contrato da API, incluindo as que quebrariam os clientes:

```bash
php bin/console ostrel:openapi:dump --output=openapi.json
git diff --exit-code openapi.json
```

`ostrel.openapi.enabled: false` desativa a geração. Veja [Configuração](../configuration.md).

O design é descrito no [ADR 0014](../../adr/0014-openapi.md).

[openapi]: https://spec.openapis.org/oas/v3.1.2.html
