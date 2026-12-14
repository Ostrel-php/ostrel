---
title: Coleções
description: "Pagine, ordene e filtre listas com #[GetList]."
source_blob: 7d28ef38f8c6
---

Uma rota que retorna uma lista é declarada com `#[GetList]`. Ela é paginada por padrão e pode ser ordenada e filtrada pelo cliente.

```php
use Ostrel\Attribute\GetList;
use Ostrel\Attribute\MapFilter;
use Ostrel\Pagination\Page;
use Ostrel\Pagination\Pagination;
use Ostrel\Sorting\Sort;

/**
 * @return Page<BookView>
 */
#[GetList('/books', sortable: ['title', 'year'], defaultSort: '-year')]
public function list(Pagination $pagination, Sort $sort, #[MapFilter] BookFilter $filter = new BookFilter()): Page
{
    $books = $this->books->search($filter, $sort, $pagination->offset(), $pagination->limit());

    return new Page(array_map(BookView::from(...), $books), $pagination, totalItems: $this->books->count($filter));
}
```

O controller recebe valores já validados e monta a consulta ele mesmo. Com o Doctrine, o [bridge Doctrine](../doctrine/lists.md) os aplica a um query builder do seu repositório.

## A resposta

`GET /books?page=2&itemsPerPage=2` responde:

```json
{
    "items": [
        {"id": 3, "title": "Foundation", "author": "Isaac Asimov"},
        {"id": 2, "title": "Hyperion", "author": "Dan Simmons"}
    ],
    "pagination": {"page": 2, "itemsPerPage": 2, "totalItems": 5, "totalPages": 3},
    "links": {
        "self": "/books?page=2&itemsPerPage=2",
        "first": "/books?page=1&itemsPerPage=2",
        "prev": "/books?page=1&itemsPerPage=2",
        "next": "/books?page=3&itemsPerPage=2",
        "last": "/books?page=3&itemsPerPage=2"
    }
}
```

- Os links são relativos ao host, então continuam funcionando atrás de um proxy. Eles mantêm os outros parâmetros da query string, como os filtros e a ordenação.
- `first`, `prev`, `next` e `last` também são enviados em um cabeçalho `Link` ([RFC 8288][rfc8288]).
- Em XML, o elemento raiz é `<collection>`, com um elemento `<item>` por item.
- Uma rota `#[GetList]` sempre responde com esse envelope, mesmo sem paginação: nesse caso, apenas `items` está presente. Ativar a paginação depois não quebra os clientes.

## Paginação

O cliente escolhe a página com dois parâmetros da query string:

| Parâmetro | Significado | Padrão |
|---|---|---|
| `page` | Número da página, a partir de 1 | `1` |
| `itemsPerPage` | Tamanho da página | `30`, ou o `itemsPerPage` da rota |

- Um tamanho de página acima do máximo, `500` por padrão, é reduzido a esse máximo.
- Um número ou tamanho de página que não seja um inteiro positivo gera um problema `400`.
- Uma página depois da última gera `200` sem nenhum item.

O argumento `Pagination` contém a página pedida pelo cliente: `page`, `itemsPerPage`, e o `offset()` e o `limit()` da consulta. Ele só pode ser pedido em uma rota `#[GetList]` paginada.

### O resultado `Page`

Uma rota paginada retorna uma `Page`, os itens da página com a paginação:

```php
return new Page($items, $pagination, totalItems: 95); // With a total
return new Page($items, $pagination);                 // Without a total
return Page::fromArray($allItems, $pagination);       // Slices a list held in memory
```

Contar os itens de uma tabela grande pode ser custoso. Sem um total, a resposta não tem `totalItems`, `totalPages` nem o link `last`, e fornece um link `next` quando a página está cheia.

`$page->withItems($views)` retorna a mesma página com outros itens, como DTOs de saída construídos a partir de entidades. A opção `map` de `#[Serialize]` também se aplica a cada item:

```php
#[GetList('/books')]
#[Serialize(map: BookView::class)]
public function list(Pagination $pagination): Page
{
    return new Page($this->books->findPage($pagination), $pagination);
}
```

O PHPDoc `@return Page<BookView>` informa o tipo dos itens ao [OpenAPI](openapi.md).

Uma rota paginada que retorna outra coisa que não uma `Page` falha, em vez de enviar uma coleção sem limite.

### Configurações

| Argumento de `#[GetList]` | Significado | Padrão |
|---|---|---|
| `pagination` | `true` para números de página, `'cursor'` para [cursores](#paginação-por-cursor), `false` para nenhuma | `true` |
| `itemsPerPage` | Tamanho de página da rota | `ostrel.pagination.items_per_page` |

Com `pagination: false`, o controller retorna um array ou qualquer iterável.

O tamanho de página padrão, o máximo e os nomes dos parâmetros são definidos em `ostrel.pagination`. `max_items_per_page: false` remove o máximo: só você pode removê-lo, nunca um cliente. Veja [Configuração](../configuration.md).

## Paginação por cursor

Com números de página, uma página distante custa tanto quanto todas as linhas que vêm antes dela, e uma lista que muda durante a leitura repete ou pula itens. Um cursor resolve os dois problemas: a página começa depois do último item da anterior.

```php
use Ostrel\Pagination\CursorPage;
use Ostrel\Pagination\CursorPagination;

/**
 * @return CursorPage<BookView>
 */
#[GetList('/books', pagination: 'cursor', sortable: ['title'], defaultSort: 'title')]
public function list(CursorPagination $pagination, Sort $sort): CursorPage
{
    return $this->books->after($pagination->cursor, $pagination->itemsPerPage, $sort);
}
```

`GET /books?itemsPerPage=2` responde:

```json
{
    "items": [{"title": "Dune"}, {"title": "Dune Messiah"}],
    "pagination": {"itemsPerPage": 2},
    "links": {
        "self": "/books?itemsPerPage=2",
        "first": "/books?itemsPerPage=2",
        "next": "/books?itemsPerPage=2&cursor=eyJvcmRlciI6..."
    }
}
```

- O cliente segue os links: um cursor é uma string opaca, fornecida pela resposta anterior. Sem `cursor`, a primeira página é retornada.
- `itemsPerPage` funciona como com números de página. Um `cursor` vazio ou que não seja uma string gera um problema `400`.
- Não há total nem link `last`: o cliente não pode saltar para uma página.
- `first`, `prev` e `next` também são enviados no cabeçalho `Link`.

O argumento `CursorPagination` contém `cursor`, `null` para a primeira página, e `itemsPerPage`. A rota retorna uma `CursorPage`: os itens, a paginação e os cursores das páginas seguinte e anterior, `null` quando não há nenhuma.

```php
return new CursorPage($items, $pagination, next: $nextCursor, previous: $previousCursor);
```

A forma de construir um cursor fica a seu critério. Com o Doctrine, `QueryPaginator::paginateByCursor()` os constrói: veja [Listas com o bridge](../doctrine/lists.md#paginação-por-cursor). `withItems()` e a opção `map` de `#[Serialize]` funcionam como com `Page`.

O nome do parâmetro é definido com `ostrel.pagination.cursor_parameter`.

## Ordenação

O cliente escolhe a ordem com o parâmetro `sort`, uma lista de campos separados por vírgula. Um `-` no início indica ordem decrescente:

```
GET /books?sort=-year,title
```

A rota declara os campos pelos quais o cliente pode ordenar e, opcionalmente, uma ordem padrão:

```php
#[GetList('/books', sortable: ['title', 'year'], defaultSort: '-year')]
```

O argumento `Sort` contém a ordem: a padrão quando o cliente não informa nenhuma, ou nenhum campo. É uma lista de `SortField`, cada um com um `field` e uma [`\SortDirection`][sort-direction]:

```php
foreach ($sort as $field) {
    $query->addOrderBy('b.'.$field->field, \SortDirection::Descending === $field->direction ? 'DESC' : 'ASC');
}

$sort->direction('year'); // \SortDirection::Descending, or null when not sorted on
```

Um campo desconhecido, um campo informado duas vezes ou um valor malformado gera um problema `400` que lista os campos ordenáveis:

```json
{
    "type": "about:blank",
    "title": "Bad Request",
    "status": 400,
    "detail": "The field \"price\" is not sortable. Sortable fields: \"title\", \"year\".",
    "instance": "urn:uuid:e7db0771-dcdf-419c-ac74-fff09cf32cfc"
}
```

- `Sort` só pode ser pedido em uma rota com campos `sortable`.
- A ordenação também funciona sem paginação.

:::caution
Os nomes dos campos vêm do cliente: associe cada um a uma coluna escolhida por você, como acima, em vez de inseri-lo tal como está em uma consulta. Apenas os campos `sortable` podem chegar ao controller.
:::

## Filtros

Um filtro é um DTO mapeado a partir da query string por `#[MapFilter]`. O Ostrel não define nenhuma linguagem de filtro: as propriedades do DTO são os filtros.

```php
use Symfony\Component\Validator\Constraints as Assert;

final readonly class BookFilter
{
    public function __construct(
        public ?string $author = null,
        #[Assert\Range(min: 1900, max: 2100)]
        public ?int $publishedAfter = null,
    ) {
    }
}
```

```
GET /books?author=Frank%20Herbert&publishedAfter=1960
```

- `#[MapFilter]` é o `#[MapQueryString]` do Symfony, com status `400` para valores inválidos em vez de `404`. Ele aceita os mesmos argumentos.
- O Symfony mapeia listas (`tags[]=a&tags[]=b`) e objetos aninhados (`price[gte]=10`), com `#[Assert\Valid]` no DTO aninhado.
- Parâmetros desconhecidos são ignorados.
- O valor padrão, `= new BookFilter()`, fornece um filtro ao controller mesmo quando a query string está vazia.

Os parâmetros de paginação e de ordenação são reservados: um filtro não pode ter uma propriedade `page`, `itemsPerPage` ou `sort`, nem `cursor` em uma rota por cursor, nem com os nomes que você configurou. Isso é verificado na compilação do container, para os controllers registrados como serviços e para os handlers, com os nomes dados por `#[SerializedName]`. Um name converter do serializer, como snake case, não é levado em conta.

## Em um DTO

Em uma [rota declarada em um DTO](dto-routes.md), o DTO de filtro carrega a rota `#[GetList]`:

```php
#[GetList('/books', handler: ListBooksHandler::class, sortable: ['title'])]
final readonly class BookFilter
{
    public function __construct(
        public ?string $author = null,
    ) {
    }
}

final readonly class ListBooksHandler
{
    /**
     * @return Page<BookView>
     */
    public function __invoke(#[MapFilter] BookFilter $filter, Pagination $pagination, Sort $sort): Page
    {
        // ...
    }
}
```

O design é descrito no [ADR 0011](../../adr/0011-collections-and-pagination.md), no [ADR 0013](../../adr/0013-filtering-and-sorting.md) e no [ADR 0022](../../adr/0022-cursor-pagination.md).

[rfc8288]: https://www.rfc-editor.org/rfc/rfc8288
[sort-direction]: https://www.php.net/releases/8.6/en.php
