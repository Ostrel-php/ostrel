---
title: Entités dans les routes
description: Charger l'entité d'une route à partir de son chemin, et la tenir à l'écart des réponses.
source_blob: 056d50aa163c
---

Ostrel fonctionne avec n'importe quelle source de données. Avec Doctrine ORM 3.7 ou supérieur et DoctrineBundle 3, il ajoute un bridge : des outils pour les [listes](lists.md), et quelques corrections de la façon dont Symfony charge les entités. Le bridge est activé dès que DoctrineBundle est enregistré, sans rien à configurer.

```bash
composer require symfony/orm-pack
```

## Charger l'entité d'une route

Symfony charge l'entité typée sur un argument à partir du chemin. `{id:book}` lit l'argument `book` par son champ `id` :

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

- La signature indique ce qui est chargé : `Book $book` correspond à une requête, exécutée avant la méthode. Un autre champ de l'entité fonctionne de la même façon : `{slug:book}`.
- Un identifiant inconnu donne un problème `404`, avant la validation du payload.
- Rien n'est enregistré implicitement : la méthode appelle `flush()`.
- Il en va de même pour les handlers des [routes sur les DTO](../guides/dto-routes.md).

Pour les autres cas, comme plusieurs champs ou une méthode de repository avec des jointures, utilisez l'attribut Symfony [`#[MapEntity]`][map-entity]. Pour exécuter la requête vous-même, typez plutôt l'argument `int $id`.

### Ce qu'apporte le bridge

- **Pas de `500` sur une valeur mal formée.** PostgreSQL refuse de comparer certaines valeurs avec une colonne, comme un nombre trop grand pour une colonne entière ou un UUID mal formé : Symfony répond alors `500`. Sur les routes Ostrel, ces valeurs donnent un problème `404`, comme un identifiant inconnu. Seules les erreurs de base de données causées par la valeur sont traduites.
- **OpenAPI.** Les variables du chemin reçoivent le type de la propriété correspondante de l'entité, et l'opération décrit sa réponse `404`. Voir [OpenAPI](../guides/openapi.md).

## Les entités restent hors des réponses

Sérialiser une entité sur une route Ostrel échoue toujours, dans tous les environnements :

```json
{
    "type": "about:blank",
    "title": "Internal Server Error",
    "status": 500,
    "detail": "The Doctrine entity \"App\\Entity\\Book\" cannot be serialized by an Ostrel route. Return an output DTO, or declare one with #[Serialize(map: ...)].",
    "instance": "urn:uuid:ea2f6d00-033f-42d7-bea4-408d18959eae"
}
```

Le `detail` ci-dessus est affiché en mode debug ; en production, les clients ne voient que `Internal Server Error`. Retournez plutôt un DTO de sortie, construit avec l'ObjectMapper comme ci-dessus ou avec l'option `map` de `#[Serialize]` : voir [Réponses et formats](../guides/responses.md#dto-de-sortie).

Avec DoctrineBundle, la protection lit les métadonnées Doctrine : elle couvre les entités mappées par attributs, en XML ou en PHP, ainsi que les proxies des entités lazy.

## Générer le code

`ostrel:make:crud` écrit un controller, les DTO et le filtre d'une entité, en utilisant les mécanismes de cette page et les [listes](lists.md) du bridge. Voir [Commandes maker](../tools/maker.md).

La conception est décrite dans l'[ADR 0019](../../adr/0019-doctrine-bridge.md).

[map-entity]: https://symfony.com/doc/current/doctrine.html
