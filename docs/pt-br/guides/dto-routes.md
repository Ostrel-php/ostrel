---
title: Rotas em DTOs
description: Declare uma rota no DTO que ela aceita, tratada por uma classe invocável.
source_blob: 43a19ecafb30
---

Uma rota pode ser declarada no DTO[^dto] de entrada que ela aceita, em vez de em um controller. O DTO então mostra todo o seu contrato HTTP em um só lugar: caminho, método e payload.

```php
namespace App\Dto\Book;

use App\Handler\RenameBookHandler;
use Ostrel\Attribute\Put;
use Symfony\Component\Validator\Constraints as Assert;

#[Put('/books/{id}/title', name: 'book_rename', handler: RenameBookHandler::class)]
final readonly class RenameBook
{
    public function __construct(
        #[Assert\NotBlank]
        public string $title,
    ) {
    }
}
```

O argumento `handler` indica a classe que trata a rota. É um serviço invocável, escrito como um controller:

```php
namespace App\Handler;

use App\Dto\Book\BookView;
use App\Dto\Book\RenameBook;
use App\Exception\BookNotFound;
use App\Repository\BookRepository;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;

final readonly class RenameBookHandler
{
    public function __construct(private BookRepository $books)
    {
    }

    public function __invoke(int $id, #[MapRequestPayload] RenameBook $input): BookView
    {
        $book = $this->books->find($id) ?? throw new BookNotFound($id);
        $book->rename($input->title);

        return BookView::from($book);
    }
}
```

O handler é o controller da rota: o `debug:router` o exibe, e ele pode ser depurado como qualquer controller. O Ostrel nunca fornece um controller genérico.

## Carregando as rotas

As rotas declaradas nos DTOs são carregadas pelo recurso `ostrel.dto_routes`. A recipe do Flex o importa em `config/routes/ostrel.yaml`:

```yaml
ostrel_dto_routes:
    resource: ostrel.dto_routes
```

Os DTOs são encontrados por autoconfiguração: eles devem estar em um diretório carregado como serviços, o que é o caso de `src/` em uma aplicação Symfony. Eles são excluídos do container: um DTO nunca é um serviço.

## Regras

- O próprio handler mapeia o DTO, com `#[MapRequestPayload]` para um payload ou `#[MapQueryString]` para uma query string. Nada é mapeado implicitamente.
- Os parâmetros do caminho são argumentos do handler (`int $id`), nunca propriedades do DTO: o DTO descreve apenas o payload.
- Os atributos são repetíveis: um DTO usado por várias rotas declara cada uma delas, com o seu próprio handler.
- Uma rota sem `name` recebe o nome que o Symfony dá a um controller invocável, derivado da classe do handler.
- `handler` só é permitido em uma classe. Em um método de controller, é um erro.
- Controllers e DTOs podem declarar rotas na mesma aplicação.

A compilação do container falha, com uma mensagem que indica a classe, quando um handler não é um serviço, não tem um método público `__invoke()`, não tem nenhum argumento tipado com o DTO ou declara rotas ele mesmo.

## Quando usar

As rotas em controllers agrupam as operações de um recurso; as rotas em DTOs mantêm uma operação por classe. Ambas têm as mesmas funcionalidades: [respostas](responses.md), [erros](errors.md), [coleções](collections.md) com `#[GetList]` em um DTO de filtro, e [OpenAPI](openapi.md).

`ostrel:make:dto` gera o DTO, e `ostrel:make:handler` gera o handler, declarando a rota dele no DTO.

O design é descrito no [ADR 0008](../../adr/0008-dto-routes.md).

[^dto]: Data Transfer Object: um objeto simples que transporta dados entre o HTTP e a aplicação.
