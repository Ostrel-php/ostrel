---
title: Comandos maker
description: Gere controllers, DTOs, filtros, handlers e APIs CRUD completas.
source_blob: fa1a66d86a53
---

O Ostrel gera PHP simples que pertence à sua aplicação: nenhuma classe base, nada gerado em tempo de execução. Os comandos são construídos sobre o [MakerBundle][maker-bundle] e só existem quando ele está instalado:

```bash
composer require --dev symfony/maker-bundle
```

| Comando | Gera |
|---|---|
| `ostrel:make:crud` | Todas as classes que expõem uma entidade Doctrine |
| `ostrel:make:controller` | Um controller com uma rota do Ostrel |
| `ostrel:make:dto` | Um DTO de entrada, parcial ou de saída |
| `ostrel:make:filter` | O DTO de filtro de uma coleção |
| `ostrel:make:handler` | Um handler e a sua rota em um DTO de entrada |

Execute um comando sem argumentos para responder às perguntas dele uma a uma. Um arquivo existente nunca é sobrescrito.

## `ostrel:make:crud`

Expõe uma entidade Doctrine por meio de seis operações:

```bash
php bin/console ostrel:make:crud Book --path=/books
```

| Operação | Rota | Sucesso |
|---|---|---|
| Listar, com filtro, ordenação e paginação | `#[GetList('')]` | `200` |
| Ler | `#[Get('/{id:book<\d+>}')]` | `200` |
| Criar | `#[Post('', status: 201)]` | `201` |
| Substituir | `#[Put('/{id:book<\d+>}')]` | `200` |
| Atualização parcial | `#[Patch('/{id:book<\d+>}')]` | `200` |
| Excluir | `#[Delete('/{id:book<\d+>}')]` | `204` |

Os arquivos:

```
src/Controller/BookController.php
src/Dto/Book/CreateBook.php
src/Dto/Book/ReplaceBook.php
src/Dto/Book/UpdateBook.php
src/Dto/Book/BookView.php
src/Filter/BookFilter.php
```

O controller usa o Doctrine e o [bridge Doctrine](../doctrine/lists.md): a entidade é carregada a partir do caminho, o ObjectMapper copia os valores entre a entidade e os DTOs, e a lista passa por `QueryFilter` e `QueryPaginator`. Esta é a lista dele:

```php
/**
 * @return Page<BookView>
 */
#[GetList('', sortable: ['id', 'title', 'year', 'subtitle'], defaultSort: 'id')]
public function list(Pagination $pagination, Sort $sort, #[MapFilter] BookFilter $filter = new BookFilter()): Page
{
    $query = $this->entityManager->createQueryBuilder()->select('e')->from(Book::class, 'e');
    $this->queryFilter->apply($query, $filter);

    return $this->queryPaginator->paginate($query, $pagination, $sort, BookView::class);
}
```

- Os campos vêm da entidade. O identificador está apenas no DTO de saída, e a coluna Doctrine decide se um campo é obrigatório; o seu comprimento gera uma restrição `Length`.
- O payload `UpdateBook` segue as regras das [atualizações parciais](../guides/partial-updates.md).
- A lista filtra por igualdade e ordena por todas as colunas, exceto as JSON. Altere os operadores com `#[FilterBy]`.
- As associações ainda não são geradas: o comando lista as propriedades que ignorou.
- As entidades com identificador composto, ou identificadas por uma associação, são recusadas.

:::caution
Os DTOs contêm todas as propriedades da entidade. Remova aquelas que os clientes não devem ler nem escrever e proteja as rotas: nenhum controle de acesso é gerado.
:::

### `--pagination=cursor`

Pagina a lista por cursor em vez de por número de página (veja [Paginação por cursor](../guides/collections.md#paginação-por-cursor)):

```bash
php bin/console ostrel:make:crud Book --pagination=cursor
```

A lista então recebe uma `CursorPagination`, retorna uma `CursorPage` e chama `paginateByCursor()`. Os campos anuláveis não são ordenáveis: as linhas em que um campo ordenado é `NULL` seriam puladas.

### `--api-version`

Serve as rotas em uma [versão da API](../guides/versioning.md): o controller e os DTOs que declaram rotas recebem `#[ApiVersion]`.

```bash
php bin/console ostrel:make:crud Book --api-version=2
```

### `--style=dto`

Declara as rotas nos DTOs de entrada, com um handler por rota (veja [Rotas em DTOs](../guides/dto-routes.md)):

```bash
php bin/console ostrel:make:crud Book --style=dto --path=/books
```

```
src/Controller/BookController.php          Read and delete, which have no input DTO
src/Dto/Book/CreateBook.php                #[Post] route
src/Dto/Book/ReplaceBook.php               #[Put] route
src/Dto/Book/UpdateBook.php                #[Patch] route
src/Dto/Book/BookView.php
src/Filter/BookFilter.php                  #[GetList] route
src/Handler/Book/CreateBookHandler.php
src/Handler/Book/ListBookHandler.php
src/Handler/Book/ReplaceBookHandler.php
src/Handler/Book/UpdateBookHandler.php
```

## `ostrel:make:dto`

```bash
php bin/console ostrel:make:dto Book\\CreateBook --from=Book
php bin/console ostrel:make:dto Book\\UpdateBook --type=partial --from=Book
php bin/console ostrel:make:dto Book\\BookView --type=output --from=Book
```

| Opção | Significado |
|---|---|
| `--type` | `input`, o padrão, com as restrições que os seus tipos implicam; `partial`, o payload de uma [requisição `PATCH`](../guides/partial-updates.md); `output`, retornado aos clientes |
| `--from` | Classe cujas propriedades são copiadas, como uma entidade. O nome curto de uma entidade é aceito. Sem essa opção, os campos são perguntados um a um |

Escalares, arrays, datas, backed enums e UIDs do Symfony são suportados. As outras propriedades são ignoradas e listadas.

## `ostrel:make:filter`

```bash
php bin/console ostrel:make:filter Book --from=Book
```

Escreve `src/Filter/BookFilter.php`. Todas as propriedades são opcionais, e os nomes reservados pela paginação e pela ordenação são recusados.

## `ostrel:make:handler`

Escreve o handler de um DTO de entrada ou de um filtro existente, e declara a sua rota no DTO:

```bash
php bin/console ostrel:make:handler Book\\PublishBook --method=post --path=/books/{id}/publish
```

```php
#[Post('/books/{id}/publish', handler: PublishBookHandler::class, status: 201)]
final readonly class PublishBook
{
    // ...
}

final readonly class PublishBookHandler
{
    public function __invoke(string $id, #[MapRequestPayload] PublishBook $input): void
    {
        // TODO: use the input, and return an output DTO
    }
}
```

A rota é deduzida a partir do nome do DTO, e pode ser alterada com as opções:

| DTO | Rota | Handler |
|---|---|---|
| `Book\ReplaceBook` | `#[Put('/book/{id}')]` | `Book\ReplaceBookHandler` |
| `Book\UpdateBook` | `#[Patch('/book/{id}')]` | `Book\UpdateBookHandler` |
| `BookFilter` | `#[GetList('/book')]` | `Book\ListBookHandler` |
| Outros, como `Book\CreateBook` | `#[Post('/book', status: 201)]` | `Book\CreateBookHandler` |

| Opção | Significado |
|---|---|
| `--method` | `post`, `put`, `patch` ou `get-list` |
| `--path` | Caminho da rota |
| `--name` | Nome do handler |

Apenas o atributo e os seus imports são adicionados ao DTO: o restante do arquivo mantém a sua formatação.

## `ostrel:make:controller`

```bash
php bin/console ostrel:make:controller Author
php bin/console ostrel:make:controller Author --invokable
```

Escreve um controller com uma rota `#[Get]` que retorna um array de exemplo, a ser substituído por um DTO de saída. `--invokable` escreve um único método `__invoke()`.

## Depois de gerar

O código pertence à sua aplicação: altere-o livremente. Ele não acompanha as versões seguintes do Ostrel: o [changelog][changelog] lista as mudanças do código gerado, para aplicar manualmente quando você quiser.

O design é descrito no [ADR 0017](../../adr/0017-maker.md).

[maker-bundle]: https://symfony.com/bundles/SymfonyMakerBundle/current/index.html
[changelog]: https://github.com/Ostrel-php/ostrel/blob/main/CHANGELOG.md
