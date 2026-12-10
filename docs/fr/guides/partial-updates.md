---
title: Mises à jour partielles
description: Écrire des routes PATCH qui distinguent un champ absent d'un champ mis à null.
source_blob: fa4ec49150e9
---

Une requête `PATCH` ne contient que les champs à modifier. L'application doit distinguer un champ absent, qui garde sa valeur, d'un champ mis à `null`, qui l'efface. Ostrel n'ajoute aucun type pour cela : une simple classe PHP suffit, avec le Serializer, le Validator et l'ObjectMapper de Symfony.

## Le payload

Le payload d'une route `#[Patch]` est une classe mutable dont les propriétés ont un type et **aucune valeur par défaut** :

```php
namespace App\Dto\Book;

use Symfony\Component\Validator\Constraints as Assert;

final class UpdateBook
{
    #[Assert\NotBlank(allowNull: true)]
    public string $title;

    #[Assert\Length(max: 200)]
    public ?string $subtitle;
}
```

Une propriété absente du payload reste non initialisée. L'ObjectMapper ignore les propriétés non initialisées, donc l'entité ne reçoit que les champs envoyés par le client :

```php
use Ostrel\Attribute\Patch;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\ObjectMapper\ObjectMapperInterface;

#[Patch('/books/{id:book}')]
public function update(Book $book, #[MapRequestPayload] UpdateBook $input): BookView
{
    $this->objectMapper->map($input, $book);
    $this->entityManager->flush();

    return BookView::from($book);
}
```

| Payload | `title` | `subtitle` |
|---|---|---|
| `{}` | inchangé | inchangé |
| `{"subtitle": "Part one"}` | inchangé | modifié |
| `{"subtitle": null}` | inchangé | effacé |
| `{"title": null}` | `422` | inchangé |
| `{"title": ""}` | `422` | inchangé |

Le type de la propriété détermine si `null` est accepté : `string` le refuse, `?string` efface la valeur.

## `NotBlank(allowNull: true)`

Le Validator lit une propriété absente comme `null`. Un simple `NotBlank` refuse `null`, et rendrait donc le champ obligatoire dans chaque requête. `allowNull: true` laisse passer le champ absent, et refuse toujours la chaîne vide :

| Déclaration | Absent | `null` | `""` |
|---|---|---|---|
| `#[NotBlank] public string $title;` | `422`, donc refusé à la compilation du conteneur | `422` | `422` |
| `#[NotBlank(allowNull: true)] public string $title;` | inchangé | `422` | `422` |
| `#[NotBlank(allowNull: true)] public ?string $title;` | inchangé | effacé | `422` |

`NotNull` n'est pas nécessaire : un type non nullable refuse déjà `null`.

## Vérifié à la compilation

Ces erreurs passeraient inaperçues, donc Ostrel vérifie le payload de chaque route `#[Patch]` à la compilation du conteneur. Il refuse :

- une propriété `readonly` non définie par le constructeur : le Serializer ne l'écrirait jamais, et le payload serait perdu sans erreur ;
- `NotBlank` sans `allowNull: true`, ou `NotNull`, sur une propriété sans valeur par défaut : un champ absent serait refusé.

```
The constraint "Symfony\Component\Validator\Constraints\NotBlank" of "App\Dto\Book\UpdateBook::$title",
mapped by the #[Patch] route of "App\Controller\BookController::update()", rejects the requests that do not
hold this field. Use "NotBlank(allowNull: true)": a type that is not nullable already rejects null.
```

La vérification couvre les controllers enregistrés comme services et les handlers des [routes sur les DTO](dto-routes.md). Un payload initialisé par son constructeur reste autorisé, lorsque l'application n'a pas besoin de la distinction.

## Lire le payload vous-même

Lire une propriété non initialisée lève une `Error`. Sans ObjectMapper, vérifiez-la d'abord :

```php
$class = new \ReflectionClass($input);
if ($class->getProperty('subtitle')->isInitialized($input)) {
    $book->setSubtitle($input->subtitle);
}
```

## OpenAPI

Dans le [document OpenAPI](openapi.md), le payload d'une opération `#[Patch]` n'a aucune propriété obligatoire. Une classe également utilisée par une autre opération reçoit un second schéma, suffixé par `-Partial`, lorsque les propriétés obligatoires diffèrent.

## Limites

- Seuls les champs de premier niveau sont partiels : un objet imbriqué est remplacé en entier, contrairement à [JSON Merge Patch][rfc7396].
- [JSON Patch][rfc6902], une liste d'opérations, n'est pas pris en charge.
- XML n'a pas de `null` : un client qui envoie du XML ne peut pas effacer un champ.

La conception est décrite dans l'[ADR 0018](../../adr/0018-partial-updates.md).

[rfc7396]: https://www.rfc-editor.org/rfc/rfc7396
[rfc6902]: https://www.rfc-editor.org/rfc/rfc6902
