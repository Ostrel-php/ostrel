---
title: Routes et controllers
description: Déclarer les routes d'une API avec un attribut par méthode HTTP.
source_blob: 1cef675e239a
---

Un controller Ostrel est un controller Symfony. Ses routes sont déclarées avec un attribut par méthode HTTP, issu du namespace `Ostrel\Attribute` : `#[Get]`, `#[GetList]`, `#[Post]`, `#[Put]`, `#[Patch]` et `#[Delete]`.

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

| Requête | Réponse |
|---|---|
| `GET /books/1` | `200`, le livre |
| `POST /books` | `201`, le nouveau livre |
| `DELETE /books/1` | `204`, sans contenu |

## Les attributs

Chaque attribut étend l'attribut Symfony [`#[Route]`][symfony-routing] et fixe sa méthode HTTP. Il accepte les mêmes arguments, sauf `methods` : `name`, `requirements`, `defaults`, `condition`, `priority` et les autres fonctionnent comme dans Symfony.

Ostrel ajoute deux arguments :

| Argument | Signification |
|---|---|
| `status` | Code de statut de la réponse, voir [Réponses et formats](responses.md) |
| `handler` | Classe invocable qui traite une route déclarée sur un DTO, voir [Routes sur les DTO](dto-routes.md) |

`#[GetList]` déclare une route qui retourne une collection, avec ses propres arguments pour la pagination et le tri : voir [Collections](collections.md).

L'attribut Symfony `#[Route]` fonctionne toujours, et les deux peuvent être combinés. Dans l'exemple ci-dessus, `#[Route('/books')]` sur la classe préfixe tous les chemins. Une route déclarée avec `#[Route]` seul garde le comportement de Symfony : son controller retourne une `Response`, ou utilise l'attribut Symfony `#[Serialize]`.

## Arguments du controller

Les arguments sont résolus par Symfony, comme dans n'importe quel controller :

- les paramètres du chemin (`int $id`), selon le type de l'argument ;
- le payload de la requête, transformé en DTO[^dto] et validé par [`#[MapRequestPayload]`][symfony-mapping] ;
- la query string, transformée par `#[MapQueryString]`, ou par `#[MapFilter]` sur une liste ;
- les entités Doctrine chargées depuis le chemin (`Book $book`), voir [Entités dans les routes](../doctrine/entities.md).

Ostrel ajoute les arguments `Pagination` et `Sort` des routes de collection.

## Ce que retourne le controller

Le controller retourne un objet, un tableau ou `null`. Ostrel le sérialise dans le format demandé par le client : aucune `Response` à construire. Une `Response` retournée par le controller est envoyée telle quelle.

Les entités ne sont jamais sérialisées : retournez un DTO de sortie, comme `BookView` ci-dessus. [Réponses et formats](responses.md) détaille les règles.

## Erreurs

Une exception levée par le controller devient un problème [RFC 9457][rfc9457]. Dans l'exemple, `BookNotFound` déclare son statut et son type de problème avec `#[Problem]` :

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

Voir [Erreurs](errors.md).

La conception des attributs est décrite dans l'[ADR 0005](../../adr/0005-routing-attributes.md).

[^dto]: Data Transfer Object : un objet simple qui transporte des données entre HTTP et l'application.

[symfony-routing]: https://symfony.com/doc/current/routing.html
[symfony-mapping]: https://symfony.com/doc/current/controller.html#automatic-mapping-of-the-request
[rfc9457]: https://www.rfc-editor.org/rfc/rfc9457
