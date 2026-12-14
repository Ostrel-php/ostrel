---
title: Collections
description: "Paginer, trier et filtrer des listes avec #[GetList]."
source_blob: 7d28ef38f8c6
---

Une route qui retourne une liste se déclare avec `#[GetList]`. Elle est paginée par défaut, et peut être triée et filtrée par le client.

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

Le controller reçoit des valeurs validées, et construit lui-même sa requête. Avec Doctrine, le [bridge Doctrine](../doctrine/lists.md) les applique à un query builder de votre repository.

## La réponse

`GET /books?page=2&itemsPerPage=2` répond :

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

- Les liens sont relatifs à l'hôte, ils continuent donc de fonctionner derrière un proxy. Ils conservent les autres paramètres de la query string, comme les filtres et l'ordre de tri.
- `first`, `prev`, `next` et `last` sont aussi envoyés dans un en-tête `Link` ([RFC 8288][rfc8288]).
- En XML, l'élément racine est `<collection>`, avec un élément `<item>` par élément de la liste.
- Une route `#[GetList]` répond toujours avec cette enveloppe, même sans pagination : seul `items` est alors présent. Activer la pagination plus tard ne casse pas les clients.

## Pagination

Le client choisit la page avec deux paramètres de la query string :

| Paramètre | Signification | Valeur par défaut |
|---|---|---|
| `page` | Numéro de page, à partir de 1 | `1` |
| `itemsPerPage` | Taille de page | `30`, ou le `itemsPerPage` de la route |

- Une taille de page supérieure au maximum, `500` par défaut, est ramenée à ce maximum.
- Un numéro ou une taille de page qui n'est pas un entier positif donne un problème `400`.
- Une page au-delà de la dernière donne `200` sans aucun élément.

L'argument `Pagination` contient la page demandée par le client : `page`, `itemsPerPage`, ainsi que l'`offset()` et la `limit()` de la requête. Il ne peut être demandé que sur une route `#[GetList]` paginée.

### Le résultat `Page`

Une route paginée retourne une `Page`, les éléments de la page avec la pagination :

```php
return new Page($items, $pagination, totalItems: 95); // With a total
return new Page($items, $pagination);                 // Without a total
return Page::fromArray($allItems, $pagination);       // Slices a list held in memory
```

Compter les éléments d'une grande table peut coûter cher. Sans total, la réponse n'a ni `totalItems`, ni `totalPages`, ni lien `last`, et fournit un lien `next` lorsque la page est pleine.

`$page->withItems($views)` retourne la même page avec d'autres éléments, comme des DTO de sortie construits à partir d'entités. L'option `map` de `#[Serialize]` s'applique aussi à chaque élément :

```php
#[GetList('/books')]
#[Serialize(map: BookView::class)]
public function list(Pagination $pagination): Page
{
    return new Page($this->books->findPage($pagination), $pagination);
}
```

La PHPDoc `@return Page<BookView>` donne le type des éléments à [OpenAPI](openapi.md).

Une route paginée qui retourne autre chose qu'une `Page` échoue, plutôt que d'envoyer une collection sans limite.

### Réglages

| Argument de `#[GetList]` | Signification | Valeur par défaut |
|---|---|---|
| `pagination` | `true` pour les numéros de page, `'cursor'` pour les [curseurs](#pagination-par-curseur), `false` pour aucune | `true` |
| `itemsPerPage` | Taille de page de la route | `ostrel.pagination.items_per_page` |

Avec `pagination: false`, le controller retourne un tableau ou n'importe quel itérable.

La taille de page par défaut, le maximum et le nom des paramètres se règlent sous `ostrel.pagination`. `max_items_per_page: false` supprime le maximum : vous seul pouvez le supprimer, jamais un client. Voir [Configuration](../configuration.md).

## Pagination par curseur

Avec les numéros de page, une page lointaine coûte autant que toutes les lignes qui la précèdent, et une liste qui change pendant sa lecture répète ou saute des éléments. Un curseur résout les deux problèmes : la page commence après le dernier élément de la précédente.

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

`GET /books?itemsPerPage=2` répond :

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

- Le client suit les liens : un curseur est une chaîne opaque, fournie par la réponse précédente. Sans `cursor`, la première page est retournée.
- `itemsPerPage` fonctionne comme avec les numéros de page. Un `cursor` vide ou qui n'est pas une chaîne donne un problème `400`.
- Il n'y a ni total ni lien `last` : un client ne peut pas sauter à une page.
- `first`, `prev` et `next` sont aussi envoyés dans l'en-tête `Link`.

L'argument `CursorPagination` contient `cursor`, `null` pour la première page, et `itemsPerPage`. La route retourne une `CursorPage` : les éléments, la pagination et les curseurs des pages suivante et précédente, `null` lorsqu'il n'y en a pas.

```php
return new CursorPage($items, $pagination, next: $nextCursor, previous: $previousCursor);
```

La construction d'un curseur vous appartient. Avec Doctrine, `QueryPaginator::paginateByCursor()` les construit : voir [Listes avec le bridge](../doctrine/lists.md#pagination-par-curseur). `withItems()` et l'option `map` de `#[Serialize]` fonctionnent comme avec `Page`.

Le nom du paramètre se règle avec `ostrel.pagination.cursor_parameter`.

## Tri

Le client choisit l'ordre avec le paramètre `sort`, une liste de champs séparés par des virgules. Un `-` en tête signifie un ordre décroissant :

```
GET /books?sort=-year,title
```

La route déclare les champs sur lesquels le client peut trier, et un ordre par défaut facultatif :

```php
#[GetList('/books', sortable: ['title', 'year'], defaultSort: '-year')]
```

L'argument `Sort` contient l'ordre : celui par défaut lorsque le client n'en donne aucun, ou aucun champ. C'est une liste de `SortField`, chacun avec un `field` et une [`\SortDirection`][sort-direction] :

```php
foreach ($sort as $field) {
    $query->addOrderBy('b.'.$field->field, \SortDirection::Descending === $field->direction ? 'DESC' : 'ASC');
}

$sort->direction('year'); // \SortDirection::Descending, or null when not sorted on
```

Un champ inconnu, un champ donné deux fois ou une valeur mal formée donne un problème `400` qui liste les champs triables :

```json
{
    "type": "about:blank",
    "title": "Bad Request",
    "status": 400,
    "detail": "The field \"price\" is not sortable. Sortable fields: \"title\", \"year\".",
    "instance": "urn:uuid:e7db0771-dcdf-419c-ac74-fff09cf32cfc"
}
```

- `Sort` ne peut être demandé que sur une route avec des champs `sortable`.
- Le tri fonctionne aussi sans pagination.

:::caution
Les noms de champs viennent du client : associez chacun à une colonne que vous choisissez, comme ci-dessus, plutôt que de l'insérer tel quel dans une requête. Seuls les champs `sortable` peuvent atteindre le controller.
:::

## Filtres

Un filtre est un DTO transformé à partir de la query string par `#[MapFilter]`. Ostrel ne définit aucun langage de filtre : les propriétés du DTO sont les filtres.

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

- `#[MapFilter]` est le `#[MapQueryString]` de Symfony, avec un statut `400` au lieu de `404` pour les valeurs invalides. Il accepte les mêmes arguments.
- Symfony transforme les listes (`tags[]=a&tags[]=b`) et les objets imbriqués (`price[gte]=10`), avec `#[Assert\Valid]` sur le DTO imbriqué.
- Les paramètres inconnus sont ignorés.
- La valeur par défaut, `= new BookFilter()`, fournit un filtre au controller même lorsque la query string est vide.

Les paramètres de pagination et de tri sont réservés : un filtre ne peut pas avoir de propriété `page`, `itemsPerPage` ou `sort`, ni `cursor` sur une route par curseur, ni porter les noms que vous avez configurés. C'est vérifié à la compilation du conteneur, pour les controllers enregistrés comme services et pour les handlers, avec les noms donnés par `#[SerializedName]`. Un name converter du Serializer, comme le snake case, n'est pas pris en compte.

## Sur un DTO

Sur une [route déclarée sur un DTO](dto-routes.md), c'est le DTO de filtre qui porte la route `#[GetList]` :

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

La conception est décrite dans l'[ADR 0011](../../adr/0011-collections-and-pagination.md), l'[ADR 0013](../../adr/0013-filtering-and-sorting.md) et l'[ADR 0022](../../adr/0022-cursor-pagination.md).

[rfc8288]: https://www.rfc-editor.org/rfc/rfc8288
[sort-direction]: https://www.php.net/releases/8.6/en.php
