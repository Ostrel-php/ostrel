---
title: Attributs et classes
description: Tous les attributs d'Ostrel, avec leurs arguments, et les classes qu'un controller reçoit ou retourne.
source_blob: fb9e437aa234
---

## Attributs de route

`#[Get]`, `#[Post]`, `#[Put]`, `#[Patch]` et `#[Delete]`, dans `Ostrel\Attribute`, déclarent une route avec une méthode HTTP fixée. Ils se placent sur une méthode de controller, sur une classe de controller pour un controller invocable, ou sur un DTO d'entrée avec `handler`. Ils sont répétables.

Ils acceptent les arguments de l'attribut Symfony [`#[Route]`][symfony-route], sauf `methods`, plus :

| Argument | Type | Signification |
|---|---|---|
| `status` | `?int` | Code de statut de la réponse. Voir [Réponses et formats](../guides/responses.md#code-de-statut) |
| `handler` | `?class-string` | Classe invocable qui traite une route déclarée sur un DTO. Autorisé uniquement sur une classe. Voir [Routes sur les DTO](../guides/dto-routes.md) |

Les arguments Symfony : `path`, `name`, `requirements`, `options`, `defaults`, `host`, `schemes`, `condition`, `priority`, `locale`, `format`, `utf8`, `stateless`, `firewall`, `env` et `alias`.

## `#[GetList]`

Une route `GET` qui retourne une collection. Il accepte les arguments des attributs de route, plus :

| Argument | Type | Valeur par défaut | Signification |
|---|---|---|---|
| `pagination` | `bool\|'cursor'` | `true` | `true` pour les numéros de page, `'cursor'` pour les curseurs, `false` pour aucune |
| `itemsPerPage` | `?int` | `ostrel.pagination.items_per_page` | Taille de page lorsque le client n'en donne pas |
| `sortable` | `list<string>` | `[]` | Champs sur lesquels le client peut trier |
| `defaultSort` | `?string` | `null` | Ordre de tri lorsque le client n'en donne pas, comme `-year,title`. Champs triables uniquement |

Une valeur invalide, comme une taille de page inférieure à 1 ou un tri par défaut sur un champ non triable, est refusée à la lecture de l'attribut. Voir [Collections](../guides/collections.md).

## `#[MapFilter]`

Sur l'argument de filtre d'une route de collection. C'est le `#[MapQueryString]` de Symfony, avec les mêmes arguments, sauf que `validationFailedStatusCode` vaut `400` par défaut au lieu de `404`.

| Argument | Type | Valeur par défaut |
|---|---|---|
| `serializationContext` | `array` | `[]` |
| `validationGroups` | `string\|GroupSequence\|Closure\|array\|null` | `null` |
| `resolver` | `class-string` | `RequestPayloadValueResolver::class` |
| `validationFailedStatusCode` | `int` | `400` |
| `key` | `?string` | `null` |
| `mapWhenEmpty` | `bool` | `false` |

## `#[Problem]`

Sur une classe d'exception, déclare son type de problème [RFC 9457][rfc9457]. Hérité par les sous-classes.

| Argument | Type | Valeur par défaut | Signification |
|---|---|---|---|
| `type` | `?string` | `about:blank` | URI qui identifie le type de problème |
| `title` | `?string` | Le message du statut | Résumé court du type de problème |
| `status` | `?int` | Le statut de l'exception | Code de statut ; `framework.exceptions` est prioritaire |

Le message de l'exception devient `detail`, et ses propriétés publiques des membres d'extension, sauf `instance`. Voir [Erreurs](../guides/errors.md).

## `#[ApiDoc]`

Sur une méthode de controller, une classe de controller ou un DTO qui déclare des routes, complète la description OpenAPI. La méthode est prioritaire sur la classe.

| Argument | Type | Valeur par défaut |
|---|---|---|
| `summary` | `?string` | Le premier paragraphe de la PHPDoc |
| `description` | `?string` | Les paragraphes suivants de la PHPDoc |
| `tags` | `?list<string>` | Le nom court du controller ou du DTO |
| `deprecated` | `?bool` | Le tag `@deprecated` de la PHPDoc |
| `problems` | `list<class-string<Throwable>>` | `[]` |

Voir [OpenAPI](../guides/openapi.md).

## `#[ApiVersion]`

Sur une classe de controller, une méthode de controller ou un DTO qui déclare des routes, sert les routes dans une ou plusieurs versions de l'API, sous le préfixe de chaque version. La méthode est prioritaire sur la classe.

| Argument | Type | Signification |
|---|---|---|
| `...$versions` | `string` | Une ou plusieurs versions, composées de lettres, de chiffres, de `.`, de `_` et de `-` |

Voir [Versions d'API](../guides/versioning.md).

## `#[FilterBy]`

Dans `Ostrel\Bridge\Doctrine`. Sur une propriété d'un DTO de filtre, indique à `QueryFilter` comment la comparer.

| Argument | Type | Valeur par défaut | Signification |
|---|---|---|---|
| `operator` | `FilterOperator` | `FilterOperator::Equal` | `Equal`, `GreaterThan`, `GreaterThanOrEqual`, `LessThan`, `LessThanOrEqual`, `Contains`, `StartsWith` |
| `field` | `?string` | Le nom de la propriété | Champ de l'entité racine, ou chemin DQL comme `a.name` |
| `apply` | `bool` | `true` | `false` laisse la propriété à l'application |

Voir [Listes avec le bridge](../doctrine/lists.md).

## Arguments du controller

| Classe | Disponible sur | Contenu |
|---|---|---|
| `Ostrel\Pagination\Pagination` | Les routes `#[GetList]` paginées par numéro de page | `page`, `itemsPerPage`, `offset()`, `limit()` |
| `Ostrel\Pagination\CursorPagination` | Les routes `#[GetList]` avec `pagination: 'cursor'` | `cursor`, `null` pour la première page, et `itemsPerPage` |
| `Ostrel\Sorting\Sort` | Les routes `#[GetList]` avec des champs `sortable` | Une liste de `SortField`, chacun avec un `field` et une `\SortDirection` ; `direction($field)`, `isEmpty()` |

Demander l'un d'eux sur une autre route est une erreur.

## Résultats

`Ostrel\Pagination\Page`, retourné par les routes `#[GetList]` paginées :

| Membre | Signification |
|---|---|
| `new Page($items, $pagination, $totalItems = null)` | Une page, avec ou sans total |
| `Page::fromArray($items, $pagination)` | Découpe une liste gardée en mémoire |
| `withItems($items)` | La même page avec d'autres éléments, comme des DTO de sortie |
| `items`, `pagination`, `totalItems` | Les éléments, la pagination et le total |
| `totalPages()`, `hasPrevious()`, `hasNext()` | Calculés à partir des valeurs ci-dessus |

`Page` est générique : `@return Page<BookView>` donne le type des éléments à OpenAPI.

`Ostrel\Pagination\CursorPage`, retourné par les routes avec `pagination: 'cursor'`, est générique lui aussi :

| Membre | Signification |
|---|---|
| `new CursorPage($items, $pagination, $next = null, $previous = null)` | Une page, avec les curseurs des pages suivante et précédente |
| `withItems($items)` | La même page avec d'autres éléments, comme des DTO de sortie |
| `items`, `pagination`, `next`, `previous` | Les éléments, la pagination et les curseurs, `null` lorsque cette page n'existe pas |

## Services

| Service | Usage |
|---|---|
| `Ostrel\Bridge\Doctrine\QueryFilter` | `apply(QueryBuilder $query, object $filter)` : ajoute les conditions d'un DTO de filtre |
| `Ostrel\Bridge\Doctrine\QueryPaginator` | `paginate(QueryBuilder $query, Pagination $pagination, ...)` : trie, pagine et transforme une requête. `paginateByCursor(QueryBuilder $query, CursorPagination $pagination, ...)` fait de même avec un curseur |
| `Ostrel\OpenApi\OpenApiProcessorInterface` | Implémentée par vos services pour modifier le document OpenAPI |
| `Ostrel\Security\UnauthorizedHandler` | Point d'entrée et failure handler d'un firewall Symfony Security, qui répond aux `401` par des problèmes. Enregistré sous le nom `ostrel.security.unauthorized_handler` lorsque `symfony/security-http` est installé, voir [Authentification](../cookbook/authentication.md) |

`Ostrel\Security\UnauthorizedException`, le problème `401` qu'il lève, peut être listé dans `#[ApiDoc(problems: [...])]`.

## Commandes

| Commande | Usage |
|---|---|
| `ostrel:openapi:dump` | Écrit le document OpenAPI. Options : `--format=json\|yaml`, `--output=<file>`, `--api-version=<version>` |
| `ostrel:make:*` | Génèrent du code, voir [Commandes maker](../tools/maker.md) |

## Compatibilité

Les attributs, classes et services de cette page, `Ostrel\OstrelBundle`, les clés de [configuration](../configuration.md) et les commandes forment l'API publique d'Ostrel. Le comportement HTTP en fait aussi partie : paramètres de requête, enveloppe des collections, en-têtes `Link`, codes de statut et membres des réponses de problème.

À partir de la version 1.0, une version mineure ne casse jamais l'API publique. Une fonctionnalité n'est supprimée que dans une version majeure, après une version mineure où elle déclenche une dépréciation. Avant la 1.0, une version mineure peut encore la casser : le changelog indique alors quoi modifier.

Toutes les autres classes sont marquées `@internal`, et PHPStan signale leur utilisation dans votre code. Ne sont pas couverts : le code écrit par le maker, qui appartient à votre application, le contenu du document OpenAPI, le panneau du profiler et les messages d'erreur.

La politique est décrite dans l'[ADR 0021](../../adr/0021-public-api-and-compatibility.md).

[symfony-route]: https://symfony.com/doc/current/routing.html
[rfc9457]: https://www.rfc-editor.org/rfc/rfc9457
