---
title: Réponses et formats
description: Comment Ostrel transforme la valeur retournée par un controller en réponse.
source_blob: a01d8f3e4d36
---

Sur une route Ostrel, le controller retourne une valeur et Ostrel la sérialise, dans le format demandé par le client. Cette page décrit les règles. Elles s'appliquent aux routes déclarées avec un attribut Ostrel, sur un controller ou sur un DTO ; une route déclarée avec le seul attribut Symfony `#[Route]` n'est pas modifiée.

## Code de statut

Le code de statut est choisi dans cet ordre :

1. l'argument `status` de l'attribut de route, comme `#[Post('/books', status: 201)]` ;
2. le `code` d'un attribut Symfony `#[Serialize]` sur le controller, `200` s'il n'est pas précisé ;
3. `204 No Content` lorsque le controller retourne `null` ou est `void` ;
4. `200 OK`.

Un résultat `null` donne toujours un corps vide. Une `Response` retournée par le controller est envoyée telle quelle, avec son propre statut.

## Formats

Le format est négocié à partir de l'en-tête `Accept`, parmi les formats activés sous `ostrel.view.formats` :

| Format | Type de média |
|---|---|
| `json` | `application/json` |
| `xml` | `application/xml` |

```bash
curl -H 'Accept: application/xml' https://api.example.com/books/1
```

```xml
<?xml version="1.0"?>
<response><id>1</id><title>Dune</title><author>Frank Herbert</author></response>
```

- Sans en-tête `Accept`, la réponse est en JSON.
- Lorsque le client accepte plusieurs formats avec la même qualité, l'ordre de `ostrel.view.formats` tranche.
- La réponse porte le type de média demandé par le client, comme `text/xml`, ou le type standard lorsque le client a envoyé un joker.
- Lorsqu'aucun format activé n'est acceptable, la réponse est un problème `406 Not Acceptable`. Il est envoyé avant l'exécution du controller, donc rien n'est modifié. Les identifiants vérifiés par le firewall, comme `access_control`, passent avant : un client qui n'en a pas reçoit un `401`. `#[IsGranted]` est vérifié plus tard, avec le controller, donc après le `406`.
- Un format fixé par la route, avec l'argument `format`, est prioritaire.
- Les réponses négociées portent un en-tête `Vary: Accept`.
- Un controller qui ne déclare rien à sérialiser, avec un type de retour `Response`, `void`, `never` ou `null`, n'est pas négocié : un `DELETE` qui répond `204` accepte n'importe quel en-tête `Accept`.

Une route qui envoie un autre format, comme un export CSV, retourne une `Response` et fixe son format, qui donne aussi le format de ses erreurs :

```php
#[Get('/books/export', format: 'csv')]
public function export(): Response
{
    return new Response($csv, 200, ['Content-Type' => 'text/csv']);
}
```

Les navigateurs envoient `application/xml` avec une qualité supérieure à `*/*` : une page ouverte dans un navigateur reçoit du XML. Pour ne servir que du JSON :

```yaml
# config/packages/ostrel.yaml
ostrel:
    view:
        formats: [json]
```

Le JSON est écrit sans échapper les barres obliques ni les caractères Unicode : `/books` et `é` restent tels quels, au lieu de `\/books` et `\u00e9`.

Les payloads des requêtes sont décodés par `#[MapRequestPayload]` selon leur `Content-Type`, en JSON ou en XML.

Le format ne participe pas au routage : deux routes sur le même chemin, comme une page HTML et une route d'API, ne peuvent pas être distinguées par l'en-tête `Accept`. La première déclarée répond. Servez l'API sous son propre chemin, comme `/api` ou un [préfixe de version](versioning.md).

## DTO de sortie

Une entité n'est jamais sérialisée directement : la réponse contient ce que déclare un DTO[^dto] de sortie, et rien d'autre. Il y a deux façons de le construire.

Le construire dans le controller :

```php
#[Get('/books/{id}')]
public function show(Book $book): BookView
{
    return BookView::from($book);
}
```

Ou retourner l'entité, et déclarer le DTO avec l'option `map` de `#[Serialize]`. L'[ObjectMapper][object-mapper] de Symfony copie alors les propriétés de même nom :

```php
use Symfony\Component\HttpKernel\Attribute\Serialize;

#[Get('/books/{id}')]
#[Serialize(map: BookView::class)]
public function show(Book $book): Book
{
    return $book;
}
```

Sur une [collection](collections.md), `map` s'applique à chaque élément.

### La protection des entités

Sérialiser une entité Doctrine sur une route Ostrel échoue toujours, dans tous les environnements :

```
The Doctrine entity "App\Entity\Book" cannot be serialized by an Ostrel route. Return an output DTO, or declare one with #[Serialize(map: ...)].
```

La protection détecte aussi une entité imbriquée dans un DTO. Elle ne s'applique qu'aux réponses des routes Ostrel : les autres usages du Serializer dans votre application ne sont pas concernés. Les réponses en streaming (`stream: true`) ne sont pas vérifiées.

## Options de `#[Serialize]`

L'attribut Symfony `#[Serialize]` reste disponible sur le controller d'une route Ostrel, pour ce qu'Ostrel ne définit pas :

```php
#[Get('/books/{id}')]
#[Serialize(headers: ['Cache-Control' => 'max-age=60'], context: ['groups' => ['public']])]
public function show(Book $book): BookView
```

Ostrel le lit et conserve ses options `headers`, `context`, `map` et `stream`. Un `json_encode_options` passé dans le `context` remplace les options JSON d'Ostrel.

## Sans la couche de vue

`ostrel.view.enabled: false` désactive ces règles : les controllers retournent alors leur propre `Response`. L'argument `status` et `#[GetList]` ont besoin de la couche de vue, donc les utiliser provoque une erreur à la compilation du conteneur. Voir [Configuration](../configuration.md).

La conception est décrite dans l'[ADR 0009](../../adr/0009-view-layer.md).

[^dto]: Data Transfer Object : un objet simple qui transporte des données entre HTTP et l'application.

[object-mapper]: https://symfony.com/doc/current/object_mapper.html
