---
title: Respostas e formatos
description: Como o Ostrel transforma o valor retornado por um controller em uma resposta.
source_blob: a01d8f3e4d36
---

Em uma rota do Ostrel, o controller retorna um valor e o Ostrel o serializa, no formato pedido pelo cliente. Esta página descreve as regras. Elas se aplicam às rotas declaradas com um atributo do Ostrel, em um controller ou em um DTO; uma rota declarada apenas com o atributo `#[Route]` do Symfony não é alterada.

## Código de status

O código de status é escolhido nesta ordem:

1. o argumento `status` do atributo de rota, como `#[Post('/books', status: 201)]`;
2. o `code` de um atributo `#[Serialize]` do Symfony no controller, `200` quando não informado;
3. `204 No Content` quando o controller retorna `null` ou é `void`;
4. `200 OK`.

Um resultado `null` sempre gera um corpo vazio. Uma `Response` retornada pelo controller é enviada sem alteração, com o seu próprio status.

## Formatos

O formato é negociado a partir do cabeçalho `Accept`, entre os formatos ativados em `ostrel.view.formats`:

| Formato | Media type |
|---|---|
| `json` | `application/json` |
| `xml` | `application/xml` |

```bash
curl -H 'Accept: application/xml' https://api.example.com/books/1
```

```xml
<?xml version="1.0"?>
<response><id>1</id><title>Dune</title><author>Frank Herbert</author></response>
```

- Sem um cabeçalho `Accept`, a resposta é em JSON.
- Quando o cliente aceita vários formatos com a mesma qualidade, a ordem de `ostrel.view.formats` decide.
- A resposta carrega o media type pedido pelo cliente, como `text/xml`, ou o padrão quando o cliente enviou um curinga.
- Quando nenhum formato ativado é aceitável, a resposta é um problema `406 Not Acceptable`. Ele é enviado antes de o controller ser executado, então nada é alterado. As credenciais verificadas pelo firewall, como `access_control`, vêm primeiro: um cliente sem elas recebe um `401`. `#[IsGranted]` é verificado depois, com o controller, portanto após o `406`.
- Um formato fixado pela rota, com o argumento `format`, tem precedência.
- As respostas negociadas carregam um cabeçalho `Vary: Accept`.
- Um controller que não declara nada a serializar, com um tipo de retorno `Response`, `void`, `never` ou `null`, não é negociado: um `DELETE` que responde `204` aceita qualquer cabeçalho `Accept`.

Uma rota que envia outro formato, como uma exportação CSV, retorna uma `Response` e fixa o seu formato, o que também dá o formato dos seus erros:

```php
#[Get('/books/export', format: 'csv')]
public function export(): Response
{
    return new Response($csv, 200, ['Content-Type' => 'text/csv']);
}
```

Os navegadores enviam `application/xml` com uma qualidade maior que `*/*`: uma página aberta em um navegador recebe XML. Para servir apenas JSON:

```yaml
# config/packages/ostrel.yaml
ostrel:
    view:
        formats: [json]
```

O JSON é escrito sem escapar as barras e os caracteres Unicode: `/books` e `é` permanecem como estão, em vez de `\/books` e `\u00e9`.

Os payloads das requisições são decodificados por `#[MapRequestPayload]` de acordo com o seu `Content-Type`, em JSON ou XML.

O formato não participa do roteamento: duas rotas no mesmo caminho, como uma página HTML e uma rota da API, não podem ser distinguidas pelo cabeçalho `Accept`. A primeira declarada responde. Sirva a API sob o seu próprio caminho, como `/api` ou um [prefixo de versão](versioning.md).

## DTOs de saída

Uma entidade nunca é serializada diretamente: a resposta contém o que um DTO[^dto] de saída declara, e nada mais. Há duas formas de construí-lo.

Construa-o no controller:

```php
#[Get('/books/{id}')]
public function show(Book $book): BookView
{
    return BookView::from($book);
}
```

Ou retorne a entidade e declare o DTO com a opção `map` de `#[Serialize]`. O [ObjectMapper][object-mapper] do Symfony então copia as propriedades de mesmo nome:

```php
use Symfony\Component\HttpKernel\Attribute\Serialize;

#[Get('/books/{id}')]
#[Serialize(map: BookView::class)]
public function show(Book $book): Book
{
    return $book;
}
```

Em uma [coleção](collections.md), `map` se aplica a cada item.

### A proteção de entidades

Serializar uma entidade Doctrine em uma rota do Ostrel sempre falha, em todos os ambientes:

```
The Doctrine entity "App\Entity\Book" cannot be serialized by an Ostrel route. Return an output DTO, or declare one with #[Serialize(map: ...)].
```

A proteção também encontra uma entidade aninhada em um DTO. Ela só se aplica às respostas das rotas do Ostrel: os outros usos do Serializer na sua aplicação não são afetados. As respostas em streaming (`stream: true`) não são verificadas.

## Opções de `#[Serialize]`

O atributo `#[Serialize]` do Symfony continua disponível no controller de uma rota do Ostrel, para o que o Ostrel não define:

```php
#[Get('/books/{id}')]
#[Serialize(headers: ['Cache-Control' => 'max-age=60'], context: ['groups' => ['public']])]
public function show(Book $book): BookView
```

O Ostrel o lê e mantém as suas opções `headers`, `context`, `map` e `stream`. Um `json_encode_options` informado no `context` substitui as opções JSON do Ostrel.

## Sem a camada de visão

`ostrel.view.enabled: false` desativa essas regras: os controllers então retornam a sua própria `Response`. O argumento `status` e `#[GetList]` precisam da camada de visão, então usá-los é um erro na compilação do container. Veja [Configuração](../configuration.md).

O design é descrito no [ADR 0009](../../adr/0009-view-layer.md).

[^dto]: Data Transfer Object: um objeto simples que transporta dados entre o HTTP e a aplicação.

[object-mapper]: https://symfony.com/doc/current/object_mapper.html
