---
title: Listes avec le bridge
description: Filtrer, trier et paginer une requête Doctrine en quelques lignes.
source_blob: 4a6d5c26068e
---

Une [route de collection](../guides/collections.md) reçoit une `Pagination`, un `Sort` et un DTO de filtre. Le bridge Doctrine les applique à un `QueryBuilder` avec deux services, `QueryFilter` et `QueryPaginator`, que le controller appelle lui-même :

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

`GET /books?author=Ursula%20K.%20Le%20Guin&year[gte]=1970&sort=-year` répond alors :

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

Rien n'est appliqué implicitement : la requête reste la vôtre, avec ses propres jointures et conditions. Une requête qui ne convient pas au bridge continue d'utiliser Doctrine directement.

## Filtres

`QueryFilter::apply()` ajoute une condition à la requête pour chaque propriété du DTO de filtre :

| Valeur de la propriété | Condition |
|---|---|
| `null`, ou une liste vide | Aucune |
| Une liste | `IN` |
| Toute autre valeur | Égalité |

`#[FilterBy]` change l'opérateur, ou le champ comparé :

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

| Requête | Condition |
|---|---|
| `?title=dune` | Le titre contient `dune`, sans tenir compte de la casse |
| `?author=Dan%20Simmons` | `a.name = 'Dan Simmons'` |
| `?year[gte]=1970&year[lte]=1979` | `b.year >= 1970 AND b.year <= 1979` |
| `?recent=1` | Aucune : laissée au controller |

### Opérateurs

| `FilterOperator` | Condition |
|---|---|
| `Equal` | `=`, ou `IN` pour une liste. La valeur par défaut |
| `GreaterThan`, `GreaterThanOrEqual`, `LessThan`, `LessThanOrEqual` | `>`, `>=`, `<`, `<=` |
| `Contains` | Le champ contient le texte, sans tenir compte de la casse |
| `StartsWith` | Le champ commence par le texte, sans tenir compte de la casse |

`Contains` et `StartsWith` ignorent la casse sur toutes les bases de données, et échappent les jokers `%` et `_` envoyés par le client : `?title=%25` cherche un titre qui contient `%`. Un texte vide n'ajoute aucune condition.

### Champs

- Une propriété est comparée avec le champ de même nom de l'entité racine de la requête. `field` en désigne un autre, ou un champ d'une jointure avec son alias : `a.name`.
- Les propriétés d'un objet imbriqué s'appliquent au champ de la propriété qui le contient : `year[gte]` filtre sur `year`.
- Une propriété qui porte le nom d'une association, comme `author`, est comparée avec l'identifiant de l'entité associée : `?author=3`.
- `apply: false` laisse une propriété au controller, comme `recent` ci-dessus :

  ```php
  $this->queryFilter->apply($query, $filter);
  if ($filter->recent) {
      $query->andWhere('b.year >= 1970');
  }
  ```

Une valeur que la colonne ne peut pas contenir, comme un nombre hors limites, ne correspond jamais à rien, au lieu de provoquer une erreur de base de données. Les colonnes JSON ne peuvent pas être comparées, et sont refusées.

Une propriété qui n'est pas un champ de l'entité est une erreur du développeur, signalée dès la première requête : chaque propriété est vérifiée à chaque appel, même sans valeur.

Le DTO de filtre ne fait que décrire la requête : `#[FilterBy]` n'a aucun effet sans un appel à `apply()`.

## Tri et pagination

`QueryPaginator::paginate()` exécute la requête et retourne une `Page` :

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

- La requête est ordonnée selon les champs de `Sort`, sur l'entité racine, puis selon son identifiant : les pages ne se chevauchent jamais lorsque des valeurs triées sont égales. Un ordre déjà défini sur la requête passe en premier.
- `sortFields` donne le chemin DQL des champs triés qui n'appartiennent pas à l'entité racine : `['author' => 'a.name']`.
- `map` désigne le DTO de sortie des éléments, construit avec l'ObjectMapper. Sans lui, la page contient les entités : transformez-les avec `$page->withItems(...)`.
- `count: false` évite la requête de comptage : la réponse n'a alors ni total ni lien `last` (voir [Collections](../guides/collections.md#le-résultat-page)).
- Le `QueryBuilder` fourni n'est pas modifié.

Les requêtes avec une jointure sont paginées sur les entités, pas sur les lignes : une page de 30 contient 30 entités même lorsque la jointure les répète. Doctrine a alors besoin d'une requête supplémentaire, elle n'est donc utilisée que lorsque la requête a une jointure.

## Pagination par curseur

Sur une route avec `pagination: 'cursor'` (voir [Collections](../guides/collections.md#pagination-par-curseur)), `QueryPaginator::paginateByCursor()` retourne une `CursorPage` :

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

- Elle ordonne la requête comme `paginate()`, en terminant par l'identifiant, et accepte les mêmes `map` et `sortFields`. Il n'y a pas de comptage.
- Le curseur contient les valeurs des champs triés du dernier élément, et l'ordre pour lequel il a été construit. Un curseur illisible, ou construit pour un autre tri, donne un problème `400`.
- Le curseur n'est pas signé. Un client qui le modifie ne se déplace que dans les résultats autorisés par la requête.

:::danger[Les lignes avec NULL dans un champ trié sont ignorées]
Une page par curseur commence après les valeurs du dernier élément : `WHERE title > :last`. En SQL, une comparaison avec `NULL` n'est jamais vraie, donc les lignes où un champ trié vaut `NULL` n'apparaissent dans aucune page, sans erreur.

Ne rendez triables que des champs non nullables sur une route par curseur, y compris le tri par défaut et les champs de `sortFields`. `ostrel:make:crud --pagination=cursor` écarte les champs nullables pour cette raison.
:::

## Limites

- Les requêtes avec plusieurs entités racines, ou dont l'entité racine a un identifiant composite, sont refusées.
- Pour être comptée ou paginée par curseur, la requête doit sélectionner son entité racine, comme le fait `createQueryBuilder('b')`. Avec `count: false`, une requête qui sélectionne des champs ou des objets `NEW` est aussi paginée, à partir de Doctrine ORM 3.8.
- Les filtres texte comparent avec `LOWER(field) LIKE LOWER(:value)`, la valeur commençant par `%` pour `Contains` : un index simple sur la colonne n'est pas utilisé, et une grande table est lue en entier. Sur PostgreSQL, un index trigramme (`pg_trgm`) sur `LOWER(field)` sert ces filtres.

La conception est décrite dans l'[ADR 0019](../../adr/0019-doctrine-bridge.md) et l'[ADR 0022](../../adr/0022-cursor-pagination.md).
