---
title: Rotas e controllers
description: Declare as rotas de uma API com um atributo por método HTTP.
source_blob: 1cef675e239a
---

Um controller do Ostrel é um controller do Symfony. As suas rotas são declaradas com um atributo por método HTTP, do namespace `Ostrel\Attribute`: `#[Get]`, `#[GetList]`, `#[Post]`, `#[Put]`, `#[Patch]` e `#[Delete]`.

```php
namespace App\Controller;

use App\Dto\Book\BookView;
use App\Dto\Book\CreateBook;
use App\Exception\BookNotFound;
use App\Repository\BookRepository;
use Ostrel\Attribute\Delete;
use Ostrel\Attribute\Get;
use Ostrel\Attribute\Post;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/books')]
final readonly class BookController
{
    public function __construct(private BookRepository $books)
    {
    }

    #[Get('/{id}', requirements: ['id' => '\d+'])]
    public function show(int $id): BookView
    {
        $book = $this->books->find($id) ?? throw new BookNotFound($id);

        return BookView::from($book);
    }

    #[Post('', status: 201)]
    public function create(#[MapRequestPayload] CreateBook $input): BookView
    {
        $book = $this->books->add($input->title, $input->author);

        return BookView::from($book);
    }

    #[Delete('/{id}')]
    public function delete(int $id): void
    {
        $this->books->remove($id);
    }
}
```

| Requisição | Resposta |
|---|---|
| `GET /books/1` | `200`, o livro |
| `POST /books` | `201`, o novo livro |
| `DELETE /books/1` | `204`, sem conteúdo |

## Os atributos

Cada atributo estende o atributo [`#[Route]`][symfony-routing] do Symfony e fixa o seu método HTTP. Ele aceita os mesmos argumentos, sem `methods`: `name`, `requirements`, `defaults`, `condition`, `priority` e os demais funcionam como no Symfony.

O Ostrel adiciona dois argumentos:

| Argumento | Significado |
|---|---|
| `status` | Código de status da resposta, veja [Respostas e formatos](responses.md) |
| `handler` | Classe invocável que trata uma rota declarada em um DTO, veja [Rotas em DTOs](dto-routes.md) |

`#[GetList]` declara uma rota que retorna uma coleção, com os seus próprios argumentos de paginação e de ordenação: veja [Coleções](collections.md).

O atributo `#[Route]` do Symfony continua funcionando, e os dois podem ser combinados. No exemplo acima, `#[Route('/books')]` na classe prefixa todos os caminhos. Uma rota declarada apenas com `#[Route]` mantém o comportamento do Symfony: o seu controller retorna uma `Response` ou usa o atributo `#[Serialize]` do Symfony.

## Argumentos do controller

Os argumentos são resolvidos pelo Symfony, como em qualquer controller:

- os parâmetros do caminho (`int $id`), com o tipo do argumento;
- o payload da requisição, mapeado para um DTO[^dto] e validado por [`#[MapRequestPayload]`][symfony-mapping];
- a query string, mapeada por `#[MapQueryString]`, ou por `#[MapFilter]` em uma lista;
- as entidades Doctrine carregadas a partir do caminho (`Book $book`), veja [Entidades nas rotas](../doctrine/entities.md).

O Ostrel adiciona os argumentos `Pagination` e `Sort` das rotas de coleção.

## O que o controller retorna

O controller retorna um objeto, um array ou `null`. O Ostrel o serializa no formato pedido pelo cliente: nenhuma `Response` a construir. Uma `Response` retornada pelo controller é enviada sem alteração.

As entidades nunca são serializadas: retorne um DTO de saída, como o `BookView` acima. [Respostas e formatos](responses.md) detalha as regras.

## Erros

Uma exceção lançada pelo controller se torna um problema da [RFC 9457][rfc9457]. No exemplo, `BookNotFound` declara o seu status e o seu tipo de problema com `#[Problem]`:

```json
{
    "type": "https://api.example.com/problems/book-not-found",
    "title": "Book not found",
    "status": 404,
    "detail": "No book has the identifier 99.",
    "instance": "urn:uuid:25dfd9e2-c237-487e-ab38-0e56081d261e",
    "bookId": 99
}
```

Veja [Erros](errors.md).

O design dos atributos é descrito no [ADR 0005](../../adr/0005-routing-attributes.md).

[^dto]: Data Transfer Object: um objeto simples que transporta dados entre o HTTP e a aplicação.

[symfony-routing]: https://symfony.com/doc/current/routing.html
[symfony-mapping]: https://symfony.com/doc/current/controller.html#automatic-mapping-of-the-request
[rfc9457]: https://www.rfc-editor.org/rfc/rfc9457
