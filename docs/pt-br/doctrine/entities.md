---
title: Entidades nas rotas
description: Carregue a entidade de uma rota a partir do caminho e mantenha-a fora das respostas.
source_blob: 056d50aa163c
---

O Ostrel funciona com qualquer fonte de dados. Com o Doctrine ORM 3.7 ou superior e o DoctrineBundle 3, ele adiciona um bridge: helpers para [listas](lists.md) e algumas correções na forma como o Symfony carrega as entidades. O bridge é ativado assim que o DoctrineBundle é registrado, sem nada a configurar.

```bash
composer require symfony/orm-pack
```

## Carregando a entidade de uma rota

O Symfony carrega a partir do caminho a entidade tipada em um argumento. `{id:book}` lê o argumento `book` pelo seu campo `id`:

```php
use App\Entity\Book;
use Ostrel\Attribute\Get;
use Ostrel\Attribute\Patch;

#[Get('/books/{id:book<\d+>}')]
public function show(Book $book): BookView
{
    return $this->objectMapper->map($book, BookView::class);
}

#[Patch('/books/{id:book<\d+>}')]
public function update(Book $book, #[MapRequestPayload] UpdateBook $input): BookView
{
    $this->objectMapper->map($input, $book);
    $this->entityManager->flush();

    return $this->objectMapper->map($book, BookView::class);
}
```

- A assinatura diz o que é carregado: `Book $book` é uma consulta, executada antes do método. Outro campo da entidade funciona da mesma forma: `{slug:book}`.
- Um identificador desconhecido gera um problema `404`, antes de o payload ser validado.
- Nada é salvo implicitamente: o método chama `flush()`.
- O mesmo funciona nos handlers das [rotas em DTOs](../guides/dto-routes.md).

Para os outros casos, como vários campos ou um método de repositório com joins, use o atributo [`#[MapEntity]`][map-entity] do Symfony. Para executar a consulta você mesmo, tipe o argumento como `int $id`.

### O que o bridge adiciona

- **Nenhum `500` para um valor malformado.** O PostgreSQL se recusa a comparar alguns valores com uma coluna, como um número grande demais para uma coluna inteira ou um UUID malformado: o Symfony então responde `500`. Nas rotas do Ostrel, esses valores geram um problema `404`, como um identificador desconhecido. Apenas os erros de banco de dados causados pelo valor são convertidos.
- **OpenAPI.** As variáveis do caminho recebem o tipo da propriedade correspondente da entidade, e a operação descreve a sua resposta `404`. Veja [OpenAPI](../guides/openapi.md).

## As entidades ficam fora das respostas

Serializar uma entidade em uma rota do Ostrel sempre falha, em todos os ambientes:

```json
{
    "type": "about:blank",
    "title": "Internal Server Error",
    "status": 500,
    "detail": "The Doctrine entity \"App\\Entity\\Book\" cannot be serialized by an Ostrel route. Return an output DTO, or declare one with #[Serialize(map: ...)].",
    "instance": "urn:uuid:ea2f6d00-033f-42d7-bea4-408d18959eae"
}
```

O `detail` acima é exibido no modo debug; em produção, os clientes veem apenas `Internal Server Error`. Retorne um DTO de saída, construído com o ObjectMapper como acima ou com a opção `map` de `#[Serialize]`: veja [Respostas e formatos](../guides/responses.md#dtos-de-saída).

Com o DoctrineBundle, a proteção lê os metadados do Doctrine: ela abrange as entidades mapeadas com atributos, XML ou PHP, e os proxies das entidades lazy.

## Gerando o código

`ostrel:make:crud` escreve um controller, os DTOs e o filtro de uma entidade, usando os mecanismos desta página e as [listas](lists.md) do bridge. Veja [Comandos maker](../tools/maker.md).

O design é descrito no [ADR 0019](../../adr/0019-doctrine-bridge.md).

[map-entity]: https://symfony.com/doc/current/doctrine.html
