---
title: Routes sur les DTO
description: Déclarer une route sur le DTO qu'elle accepte, traitée par une classe invocable.
source_blob: 43a19ecafb30
---

Une route peut être déclarée sur le DTO[^dto] d'entrée qu'elle accepte, plutôt que sur un controller. Le DTO montre alors tout son contrat HTTP au même endroit : chemin, méthode et payload.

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

L'argument `handler` désigne la classe qui traite la route. C'est un service invocable, écrit comme un controller :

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

Le handler est le controller de la route : `debug:router` l'affiche, et il se débogue comme n'importe quel controller. Ostrel ne fournit jamais de controller générique.

## Charger les routes

Les routes déclarées sur les DTO sont chargées par la ressource `ostrel.dto_routes`. La recipe Flex l'importe dans `config/routes/ostrel.yaml` :

```yaml
ostrel_dto_routes:
    resource: ostrel.dto_routes
```

Les DTO sont trouvés par autoconfiguration : ils doivent se trouver dans un répertoire chargé comme services, ce qui est le cas de `src/` dans une application Symfony. Ils sont exclus du conteneur : un DTO n'est jamais un service.

## Règles

- Le handler transforme lui-même le DTO, avec `#[MapRequestPayload]` pour un payload ou `#[MapQueryString]` pour une query string. Rien n'est transformé implicitement.
- Les paramètres du chemin sont des arguments du handler (`int $id`), jamais des propriétés du DTO : le DTO ne décrit que le payload.
- Les attributs sont répétables : un DTO utilisé par plusieurs routes les déclare toutes, chacune avec son propre handler.
- Une route sans `name` reçoit le nom que Symfony donne à un controller invocable, dérivé de la classe du handler.
- `handler` n'est autorisé que sur une classe. Sur une méthode de controller, c'est une erreur.
- Controllers et DTO peuvent déclarer des routes dans la même application.

La compilation du conteneur échoue, avec un message qui nomme la classe, lorsqu'un handler n'est pas un service, n'a pas de méthode publique `__invoke()`, n'a aucun argument typé avec le DTO, ou déclare lui-même des routes.

## Quand l'utiliser

Les routes sur les controllers regroupent les opérations d'une ressource ; les routes sur les DTO gardent une opération par classe. Les deux bénéficient des mêmes fonctionnalités : [réponses](responses.md), [erreurs](errors.md), [collections](collections.md) avec `#[GetList]` sur un DTO de filtre, et [OpenAPI](openapi.md).

`ostrel:make:dto` génère le DTO, et `ostrel:make:handler` le handler, en déclarant sa route sur le DTO.

La conception est décrite dans l'[ADR 0008](../../adr/0008-dto-routes.md).

[^dto]: Data Transfer Object : un objet simple qui transporte des données entre HTTP et l'application.
