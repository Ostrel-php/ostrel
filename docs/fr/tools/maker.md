---
title: Commandes maker
description: Générer des controllers, des DTO, des filtres, des handlers et des API CRUD complètes.
source_blob: fa1a66d86a53
---

Ostrel génère du PHP simple qui appartient à votre application : aucune classe de base, rien de généré au runtime. Les commandes reposent sur [MakerBundle][maker-bundle], et n'existent que lorsqu'il est installé :

```bash
composer require --dev symfony/maker-bundle
```

| Commande | Génère |
|---|---|
| `ostrel:make:crud` | Toutes les classes qui exposent une entité Doctrine |
| `ostrel:make:controller` | Un controller avec une route Ostrel |
| `ostrel:make:dto` | Un DTO d'entrée, partiel ou de sortie |
| `ostrel:make:filter` | Le DTO de filtre d'une collection |
| `ostrel:make:handler` | Un handler, et sa route sur un DTO d'entrée |

Lancez une commande sans arguments pour répondre à ses questions une par une. Un fichier existant n'est jamais écrasé.

## `ostrel:make:crud`

Expose une entité Doctrine à travers six opérations :

```bash
php bin/console ostrel:make:crud Book --path=/books
```

| Opération | Route | Succès |
|---|---|---|
| Lister, avec filtre, tri et pagination | `#[GetList('')]` | `200` |
| Lire | `#[Get('/{id:book<\d+>}')]` | `200` |
| Créer | `#[Post('', status: 201)]` | `201` |
| Remplacer | `#[Put('/{id:book<\d+>}')]` | `200` |
| Mise à jour partielle | `#[Patch('/{id:book<\d+>}')]` | `200` |
| Supprimer | `#[Delete('/{id:book<\d+>}')]` | `204` |

Les fichiers :

```
src/Controller/BookController.php
src/Dto/Book/CreateBook.php
src/Dto/Book/ReplaceBook.php
src/Dto/Book/UpdateBook.php
src/Dto/Book/BookView.php
src/Filter/BookFilter.php
```

Le controller utilise Doctrine et le [bridge Doctrine](../doctrine/lists.md) : l'entité est chargée à partir du chemin, l'ObjectMapper copie les valeurs entre l'entité et les DTO, et la liste passe par `QueryFilter` et `QueryPaginator`. Voici sa liste :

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

- Les champs viennent de l'entité. L'identifiant n'apparaît que dans le DTO de sortie, et la colonne Doctrine détermine si un champ est obligatoire ; sa longueur donne une contrainte `Length`.
- Le payload `UpdateBook` suit les règles des [mises à jour partielles](../guides/partial-updates.md).
- La liste filtre par égalité, et trie sur toutes les colonnes sauf les colonnes JSON. Changez les opérateurs avec `#[FilterBy]`.
- Les associations ne sont pas encore générées : la commande liste les propriétés qu'elle a ignorées.
- Les entités avec un identifiant composite, ou identifiées par une association, sont refusées.

:::caution
Les DTO contiennent toutes les propriétés de l'entité. Retirez celles que les clients ne doivent ni lire ni écrire, et protégez les routes : aucun contrôle d'accès n'est généré.
:::

### `--pagination=cursor`

Pagine la liste par curseur au lieu du numéro de page (voir [Pagination par curseur](../guides/collections.md#pagination-par-curseur)) :

```bash
php bin/console ostrel:make:crud Book --pagination=cursor
```

La liste reçoit alors une `CursorPagination`, retourne une `CursorPage` et appelle `paginateByCursor()`. Les champs nullables ne sont pas triables : les lignes où un champ trié vaut `NULL` seraient ignorées.

### `--api-version`

Sert les routes dans une [version de l'API](../guides/versioning.md) : le controller et les DTO qui déclarent des routes reçoivent `#[ApiVersion]`.

```bash
php bin/console ostrel:make:crud Book --api-version=2
```

### `--style=dto`

Déclare les routes sur les DTO d'entrée, avec un handler par route (voir [Routes sur les DTO](../guides/dto-routes.md)) :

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

| Option | Signification |
|---|---|
| `--type` | `input`, la valeur par défaut, avec les contraintes qu'impliquent ses types ; `partial`, le payload d'une [requête `PATCH`](../guides/partial-updates.md) ; `output`, retourné aux clients |
| `--from` | Classe dont les propriétés sont copiées, comme une entité. Le nom court d'une entité est accepté. Sans cette option, les champs sont demandés un par un |

Les scalaires, les tableaux, les dates, les enums typées et les UID de Symfony sont pris en charge. Les autres propriétés sont ignorées et listées.

## `ostrel:make:filter`

```bash
php bin/console ostrel:make:filter Book --from=Book
```

Écrit `src/Filter/BookFilter.php`. Chaque propriété est facultative, et les noms réservés par la pagination et le tri sont refusés.

## `ostrel:make:handler`

Écrit le handler d'un DTO d'entrée ou d'un filtre existant, et déclare sa route sur le DTO :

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

La route est déduite du nom du DTO, et se change avec les options :

| DTO | Route | Handler |
|---|---|---|
| `Book\ReplaceBook` | `#[Put('/book/{id}')]` | `Book\ReplaceBookHandler` |
| `Book\UpdateBook` | `#[Patch('/book/{id}')]` | `Book\UpdateBookHandler` |
| `BookFilter` | `#[GetList('/book')]` | `Book\ListBookHandler` |
| Les autres, comme `Book\CreateBook` | `#[Post('/book', status: 201)]` | `Book\CreateBookHandler` |

| Option | Signification |
|---|---|
| `--method` | `post`, `put`, `patch` ou `get-list` |
| `--path` | Chemin de la route |
| `--name` | Nom du handler |

Seuls l'attribut et ses imports sont ajoutés au DTO : le reste du fichier conserve sa mise en forme.

## `ostrel:make:controller`

```bash
php bin/console ostrel:make:controller Author
php bin/console ostrel:make:controller Author --invokable
```

Écrit un controller avec une route `#[Get]` qui retourne un tableau d'exemple, à remplacer par un DTO de sortie. `--invokable` écrit une seule méthode `__invoke()`.

## Après la génération

Le code appartient à votre application : modifiez-le librement. Il ne suit pas les versions ultérieures d'Ostrel : le [changelog][changelog] liste les changements du code généré, à appliquer à la main quand vous le souhaitez.

La conception est décrite dans l'[ADR 0017](../../adr/0017-maker.md).

[maker-bundle]: https://symfony.com/bundles/SymfonyMakerBundle/current/index.html
[changelog]: https://github.com/Ostrel-php/ostrel/blob/main/CHANGELOG.md
