---
title: OpenAPI
description: Le document OpenAPI 3.1 de votre API, généré à partir du code.
source_blob: 1ff7a87df3b3
---

Ostrel génère le document [OpenAPI 3.1][openapi] de votre API à partir de ce que le code déclare déjà : routes, payloads, DTO de sortie, contraintes de validation, collections et problèmes. Aucun attribut OpenAPI n'est nécessaire.

## Obtenir le document

Le document est construit au préchauffage du cache, jamais pendant une requête. En mode debug, il est reconstruit lorsqu'une route ou une classe décrite change.

Écrivez-le sur la sortie standard ou dans un fichier, pour la CI, les exports et la génération de clients :

```bash
php bin/console ostrel:openapi:dump
php bin/console ostrel:openapi:dump --output=openapi.json
php bin/console ostrel:openapi:dump --format=yaml   # Needs symfony/yaml
```

Servez-le en HTTP en définissant son chemin :

```yaml
# config/packages/ostrel.yaml
ostrel:
    openapi:
        path: /openapi.json
        info:
            title: Library API
            version: 1.2.0
            description: Books and authors.
```

Le chemin n'est pas défini par défaut, pour que la surface de l'API ne soit pas publiée par accident. Le document est servi en JSON, par une route de la ressource `ostrel.dto_routes` que toute application Ostrel importe. Symfony Security s'applique à cette route comme à toutes les autres : protégez-la avec `access_control`.

```yaml
# config/packages/security.yaml
security:
    access_control:
        - { path: ^/openapi\.json$, roles: ROLE_ADMIN }
```

Aucune interface de documentation n'est fournie : n'importe quel visualiseur OpenAPI peut lire le document.

Avec les [versions d'API](versioning.md), chaque version a son propre document, servi sous le préfixe de la version (`/v2/openapi.json`) et écrit avec `--api-version=2`.

## Ce qui est décrit

Seules les routes déclarées avec un attribut Ostrel sont décrites : un `#[Route]` Symfony n'en dit pas assez sur ses réponses. Un processor peut en ajouter d'autres (voir plus bas).

| Source | Description |
|---|---|
| Route | Chemin, méthode et paramètres du chemin ; les `requirements` des paramètres de type chaîne deviennent un `pattern` |
| `#[MapRequestPayload]`, ou le DTO qui déclare la route | Corps de la requête |
| `#[MapUploadedFile]` | Un corps de requête `multipart/form-data`, une propriété binaire par fichier ; les `mimeTypes` d'une contrainte `File` donnent son type de contenu |
| Type de retour, ou la cible de `#[Serialize(map: ...)]` | Corps de la réponse, avec le statut de la route |
| `#[GetList]` | L'enveloppe de collection, les paramètres de pagination (numéro de page ou curseur) avec leurs limites, le paramètre `sort` avec les valeurs acceptées |
| `#[MapFilter]`, `#[MapQueryString]` | Un paramètre de query string par propriété, `price[gte]` pour les propriétés imbriquées |
| Contraintes de validation | Mots-clés JSON Schema : `minLength`, `maximum`, `enum`, `format`... |
| Problèmes | Les erreurs que chaque opération peut renvoyer, voir plus bas |

Tous les formats activés, `application/json` et `application/xml`, partagent les mêmes schémas.

Les types génériques écrits en PHPDoc sont lus aussi : `@return Page<BookView>` décrit les éléments d'une page, `@var list<string>` un tableau de chaînes.

### Contraintes de validation

Les contraintes Symfony d'un DTO deviennent des mots-clés JSON Schema. Par exemple :

```php
final readonly class CreateBook
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 200)]
        public string $title,
        #[Assert\Range(min: 1450, max: 2100)]
        public ?int $year = null,
    ) {
    }
}
```

`title` est obligatoire, avec `minLength: 1` et `maxLength: 200` ; `year` reçoit `minimum: 1450` et `maximum: 2100`. Les contraintes sans équivalent JSON Schema, comme `Callback`, `Expression` ou les vôtres, sont ignorées : le document peut être moins strict que la validation, jamais plus strict. L'[ADR 0014](../../adr/0014-openapi.md) liste chaque contrainte traduite.

### Problèmes

Le schéma `Problem` est partagé, en `application/problem+json` et en `application/problem+xml`. Chaque opération liste les problèmes qu'elle peut produire :

- `400` pour un filtre, un ordre de tri ou une page invalide ;
- `400`, `415` et `422` pour un corps de requête mal formé, dans un format non pris en charge ou invalide ;
- `406` lorsque le format est négocié ;
- les exceptions déclarées avec `#[ApiDoc(problems: [...])]`, voir plus bas.

Une exception avec un type [`#[Problem]`](errors.md) reçoit son propre schéma, qui étend `Problem` avec son `type`, son `title` et ses propriétés publiques.

## Descriptions

Le résumé et la description d'une opération viennent de la PHPDoc de la méthode du controller, ou du DTO qui déclare la route : le premier paragraphe est le résumé, les suivants la description. Les paramètres du chemin sont décrits par les tags `@param` de la méthode, les propriétés par leur propre PHPDoc, et `@deprecated` marque l'opération comme dépréciée.

```php
/**
 * Read a book.
 *
 * The book is returned with its author.
 *
 * @param int $id Identifier of the book
 */
#[Get('/books/{id}')]
public function show(int $id): BookView
```

Les opérations sont regroupées par tag : le nom court du controller, ou du DTO, sans le suffixe `Controller` (`Book` pour `BookController`).

## `#[ApiDoc]`

`#[ApiDoc]` complète ce que le code ne peut pas exprimer. Il se place sur une méthode de controller, sur une classe de controller, pour toutes ses opérations, ou sur un DTO qui déclare des routes ; la méthode est prioritaire sur la classe.

```php
use Ostrel\Attribute\ApiDoc;

#[ApiDoc(summary: 'Read a book', tags: ['Catalog'], problems: [BookNotFound::class])]
#[Get('/books/{id}')]
public function show(int $id): BookView
```

| Argument | Signification | Valeur par défaut |
|---|---|---|
| `summary` | Résumé court | Le premier paragraphe de la PHPDoc |
| `description` | Description plus longue | Les paragraphes suivants de la PHPDoc |
| `tags` | Tags qui regroupent l'opération | Le nom court du controller ou du DTO |
| `deprecated` | Indique si l'opération est dépréciée | Le tag `@deprecated` de la PHPDoc |
| `problems` | Exceptions que l'opération peut renvoyer | Aucune |
| `hidden` | Indique si l'opération est exclue du document, comme une route interne ou d'administration | `false` |

Le statut d'une exception déclarée vient de `framework.exceptions`, puis de son `#[Problem]`, puis de l'exception elle-même lorsque c'est une exception HTTP construite sans arguments, comme `NotFoundHttpException` ; `500` lorsque ce n'est pas une exception HTTP. Les exceptions Symfony construites avec des arguments, `UnauthorizedHttpException` et `MethodNotAllowedHttpException`, sont connues aussi. Une autre exception HTTP qui reçoit son statut dans son constructeur interrompt la construction du document : déclarez son statut avec `#[Problem(status: ...)]`.

Le document décrit une opération par chemin et par méthode. Deux routes qui partagent les deux, et ne diffèrent que par leur hôte ou leur condition, interrompent la construction du document : écartez-en une avec `#[ApiDoc(hidden: true)]`.

## Processors

Pour ce qu'Ostrel ne peut pas savoir, comme les schémas de sécurité, les serveurs ou les exemples, un service qui implémente `OpenApiProcessorInterface` reçoit le document et le retourne modifié :

```php
namespace App\OpenApi;

use Ostrel\OpenApi\OpenApiProcessorInterface;

final class SecurityProcessor implements OpenApiProcessorInterface
{
    public function process(array $document): array
    {
        $document['components']['securitySchemes']['bearer'] = ['type' => 'http', 'scheme' => 'bearer'];
        $document['security'] = [['bearer' => []]];

        return $document;
    }
}
```

Les processors sont autoconfigurés, et s'exécutent par priorité décroissante de leur tag `ostrel.openapi.processor`. Ils s'exécutent à la construction du document, pas à chaque requête. Dans le tableau qu'ils reçoivent, les objets JSON vides sont des instances de `\stdClass`.

## Vérifier le document en CI

Exporter le document en CI et le comparer avec la version précédente fait apparaître chaque changement du contrat de l'API, y compris ceux qui casseraient les clients :

```bash
php bin/console ostrel:openapi:dump --output=openapi.json
git diff --exit-code openapi.json
```

`ostrel.openapi.enabled: false` désactive la génération. Voir [Configuration](../configuration.md).

La conception est décrite dans l'[ADR 0014](../../adr/0014-openapi.md).

[openapi]: https://spec.openapis.org/oas/v3.1.2.html
