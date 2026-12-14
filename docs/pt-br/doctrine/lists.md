---
title: Listas com o bridge
description: Filtre, ordene e pagine uma consulta Doctrine em poucas linhas.
source_blob: 4a6d5c26068e
---

Uma [rota de coleção](../guides/collections.md) recebe uma `Pagination`, um `Sort` e um DTO de filtro. O bridge Doctrine os aplica a um `QueryBuilder` com dois serviços, `QueryFilter` e `QueryPaginator`, que o próprio controller chama:

```php
use App\Dto\Book\BookView;
use App\Filter\BookFilter;
use App\Repository\BookRepository;
use Ostrel\Attribute\GetList;
use Ostrel\Attribute\MapFilter;
use Ostrel\Bridge\Doctrine\QueryFilter;
use Ostrel\Bridge\Doctrine\QueryPaginator;
use Ostrel\Pagination\Page;
use Ostrel\Pagination\Pagination;
use Ostrel\Sorting\Sort;

final readonly class BookController
{
    public function __construct(
        private BookRepository $books,
        private QueryFilter $queryFilter,
        private QueryPaginator $queryPaginator,
    ) {
    }

    /**
     * @return Page<BookView>
     */
    #[GetList('/books', sortable: ['title', 'year', 'author'], defaultSort: 'title')]
    public function list(Pagination $pagination, Sort $sort, #[MapFilter] BookFilter $filter = new BookFilter()): Page
    {
        $query = $this->books->createQueryBuilder('b')->join('b.author', 'a');
        $this->queryFilter->apply($query, $filter);

        return $this->queryPaginator->paginate($query, $pagination, $sort, BookView::class, sortFields: ['author' => 'a.name']);
    }
}
```

`GET /books?author=Ursula%20K.%20Le%20Guin&year[gte]=1970&sort=-year` então responde:

```json
{
    "items": [{"id": 5, "title": "The Dispossessed", "year": 1974}],
    "pagination": {"page": 1, "itemsPerPage": 30, "totalItems": 1, "totalPages": 1},
    "links": {
        "self": "/books?author=Ursula%20K.%20Le%20Guin&year%5Bgte%5D=1970&sort=-year&page=1",
        "first": "/books?author=Ursula%20K.%20Le%20Guin&year%5Bgte%5D=1970&sort=-year&page=1",
        "last": "/books?author=Ursula%20K.%20Le%20Guin&year%5Bgte%5D=1970&sort=-year&page=1"
    }
}
```

Nada é aplicado implicitamente: a consulta continua sendo sua, com os seus próprios joins e condições. Uma consulta que não se encaixa no bridge continua usando o Doctrine diretamente.

## Filtros

`QueryFilter::apply()` adiciona uma condição à consulta para cada propriedade do DTO de filtro:

| Valor da propriedade | Condição |
|---|---|
| `null`, ou uma lista vazia | Nenhuma |
| Uma lista | `IN` |
| Qualquer outro valor | Igualdade |

`#[FilterBy]` altera o operador, ou o campo comparado:

```php
namespace App\Filter;

use Ostrel\Bridge\Doctrine\FilterBy;
use Ostrel\Bridge\Doctrine\FilterOperator;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class BookFilter
{
    public function __construct(
        #[FilterBy(FilterOperator::Contains)]
        public ?string $title = null,
        #[FilterBy(field: 'a.name')]
        public ?string $author = null,
        #[Assert\Valid]
        public ?YearRange $year = null,
        #[FilterBy(apply: false)]
        public ?bool $recent = null,
    ) {
    }
}

final readonly class YearRange
{
    public function __construct(
        #[FilterBy(FilterOperator::GreaterThanOrEqual)]
        public ?int $gte = null,
        #[FilterBy(FilterOperator::LessThanOrEqual)]
        public ?int $lte = null,
    ) {
    }
}
```

| Requisição | Condição |
|---|---|
| `?title=dune` | O título contém `dune`, sem diferenciar maiúsculas de minúsculas |
| `?author=Dan%20Simmons` | `a.name = 'Dan Simmons'` |
| `?year[gte]=1970&year[lte]=1979` | `b.year >= 1970 AND b.year <= 1979` |
| `?recent=1` | Nenhuma: fica a cargo do controller |

### Operadores

| `FilterOperator` | Condição |
|---|---|
| `Equal` | `=`, ou `IN` para uma lista. O padrão |
| `GreaterThan`, `GreaterThanOrEqual`, `LessThan`, `LessThanOrEqual` | `>`, `>=`, `<`, `<=` |
| `Contains` | O campo contém o texto, sem diferenciar maiúsculas de minúsculas |
| `StartsWith` | O campo começa com o texto, sem diferenciar maiúsculas de minúsculas |

`Contains` e `StartsWith` ignoram maiúsculas e minúsculas em qualquer banco de dados, e escapam os curingas `%` e `_` enviados pelo cliente: `?title=%25` procura um título que contenha `%`. Um texto vazio não adiciona nenhuma condição.

### Campos

- Uma propriedade é comparada com o campo de mesmo nome na entidade raiz da consulta. `field` indica outro campo, ou um campo de um join com o seu alias: `a.name`.
- As propriedades de um objeto aninhado se aplicam ao campo da propriedade que o contém: `year[gte]` filtra por `year`.
- Uma propriedade com o nome de uma associação, como `author`, é comparada com o identificador da entidade associada: `?author=3`.
- `apply: false` deixa uma propriedade a cargo do controller, como `recent` acima:

  ```php
  $this->queryFilter->apply($query, $filter);
  if ($filter->recent) {
      $query->andWhere('b.year >= 1970');
  }
  ```

Um valor que a coluna não comporta, como um número fora do intervalo, nunca corresponde, em vez de causar um erro de banco de dados. As colunas JSON não podem ser comparadas e são recusadas.

Uma propriedade que não é um campo da entidade é um erro do desenvolvedor, informado na primeira requisição: cada propriedade é verificada a cada chamada, mesmo sem valor.

O DTO de filtro apenas descreve a consulta: `#[FilterBy]` não tem efeito sem uma chamada a `apply()`.

## Ordenação e paginação

`QueryPaginator::paginate()` executa a consulta e retorna uma `Page`:

```php
public function paginate(
    QueryBuilder $query,
    Pagination $pagination,
    ?Sort $sort = null,
    ?string $map = null,
    array $sortFields = [],
    bool $count = true,
): Page
```

- A consulta é ordenada pelos campos de `Sort`, na entidade raiz, e depois pelo seu identificador: as páginas nunca se sobrepõem quando os valores ordenados são iguais. Uma ordenação já definida na consulta vem primeiro.
- `sortFields` fornece o caminho DQL dos campos ordenados que não pertencem à entidade raiz: `['author' => 'a.name']`.
- `map` indica o DTO de saída dos itens, construído com o ObjectMapper. Sem ele, a página contém as entidades: mapeie-as com `$page->withItems(...)`.
- `count: false` pula a consulta de contagem: a resposta então não tem total nem link `last` (veja [Coleções](../guides/collections.md#o-resultado-page)).
- O `QueryBuilder` informado não é alterado.

As consultas com join são paginadas pelas entidades, não pelas linhas: uma página de 30 contém 30 entidades mesmo quando o join as repete. O Doctrine então precisa de uma consulta a mais, por isso esse modo só é usado quando a consulta tem um join.

## Paginação por cursor

Em uma rota com `pagination: 'cursor'` (veja [Coleções](../guides/collections.md#paginação-por-cursor)), `QueryPaginator::paginateByCursor()` retorna uma `CursorPage`:

```php
/**
 * @return CursorPage<BookView>
 */
#[GetList('', pagination: 'cursor', sortable: ['title', 'publishedAt'], defaultSort: '-publishedAt')]
public function list(CursorPagination $pagination, Sort $sort, #[MapFilter] BookFilter $filter = new BookFilter()): CursorPage
{
    $query = $this->entityManager->createQueryBuilder()->select('b')->from(Book::class, 'b');
    $this->queryFilter->apply($query, $filter);

    return $this->queryPaginator->paginateByCursor($query, $pagination, $sort, BookView::class);
}
```

- Ele ordena a consulta como `paginate()`, terminando pelo identificador, e aceita os mesmos `map` e `sortFields`. Não há contagem.
- O cursor contém os valores dos campos ordenados do último item e a ordem para a qual foi construído. Um cursor que não pode ser lido, ou que foi construído para outra ordenação, gera um problema `400`.
- O cursor não é assinado. Um cliente que o altera só se move dentro dos resultados permitidos pela consulta.

:::danger[As linhas com NULL em um campo ordenado são puladas]
Uma página por cursor começa depois dos valores do último item: `WHERE title > :last`. Em SQL, uma comparação com `NULL` nunca é verdadeira, então as linhas em que um campo ordenado é `NULL` nunca aparecem em nenhuma página, sem nenhum erro.

Torne ordenáveis apenas campos não anuláveis em uma rota por cursor, incluindo a ordenação padrão e os campos de `sortFields`. `ostrel:make:crud --pagination=cursor` deixa de fora os campos anuláveis por esse motivo.
:::

## Limites

- As consultas com várias entidades raiz, ou cuja entidade raiz tem um identificador composto, são recusadas.
- Para ser contada ou paginada por cursor, a consulta deve selecionar sua entidade raiz, como faz `createQueryBuilder('b')`. Com `count: false`, uma consulta que seleciona campos ou objetos `NEW` também é paginada, a partir do Doctrine ORM 3.8.
- Os filtros de texto comparam com `LOWER(field) LIKE LOWER(:value)`, começando com `%` para `Contains`: um índice simples na coluna não é usado, e uma tabela grande é lida por inteiro. No PostgreSQL, um índice de trigramas (`pg_trgm`) em `LOWER(field)` atende a esses filtros.

O design é descrito no [ADR 0019](../../adr/0019-doctrine-bridge.md) e no [ADR 0022](../../adr/0022-cursor-pagination.md).
