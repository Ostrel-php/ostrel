---
title: Web Profiler
description: Voir quelle règle a produit le format, le statut et le problème d'une réponse.
source_blob: 96136af2e91d
---

Ostrel prend plusieurs décisions entre la route et la réponse : le format, le code de statut, la page, l'ordre de tri, le problème. Lorsqu'une réponse n'est pas celle attendue, le panneau Ostrel du [profiler Symfony][profiler] montre quelle règle l'a produite, et ce que le controller a retourné.

Le panneau apparaît dès que le profiler est installé, dans les environnements où il est activé :

```bash
composer require --dev symfony/profiler-pack
```

Il n'y a aucune option Ostrel : le panneau suit `framework.profiler`.

## Ouvrir le panneau

Une API n'a pas de page HTML pour afficher la barre d'outils. Chaque réponse profilée porte un en-tête `X-Debug-Token-Link` avec l'adresse de son profil :

```bash
curl -si 'https://localhost/books?sort=-year' | grep -i x-debug-token-link
```

Ouvrez-la, puis sélectionnez le panneau **Ostrel**. Les dernières requêtes sont aussi listées sur `/_profiler`.

## Ce qu'il affiche

| Section | Contenu |
|---|---|
| Route | Le nom, l'attribut et le controller, ou le DTO et son handler. Pour `#[GetList]` : pagination (par numéro de page ou par curseur), taille de page, champs triables et tri par défaut. La [version de l'API](../guides/versioning.md) et sa dépréciation |
| Négociation de contenu | L'en-tête `Accept` reçu, les types de média activés, le format sélectionné, et si la route l'a fixé |
| Statut | Le code de statut et sa source : le `status` de la route, un `#[Serialize]` explicite, le `204` d'un résultat `null`, le `200` par défaut, une `Response` retournée par le controller, ou une erreur |
| Collection | La page, la taille de page et le total, ou le curseur reçu et l'existence d'une page suivante ou précédente ; l'ordre de tri appliqué, et le DTO de filtre avec ses valeurs |
| Résultat du controller | La valeur retournée par le controller, avant transformation, enveloppe et sérialisation, avec la classe cible de `map` |
| Problème | Le type, le titre, le statut et l'`instance` du problème, la classe de l'exception, et l'origine de son statut : `framework.exceptions`, `#[Problem]`, l'exception elle-même ou le `500` par défaut |

L'`instance` affichée pour un problème est l'identifiant de corrélation que le client a reçu : utilisez-la pour retrouver le profil d'une erreur signalée par un client pendant le développement.

## Limites

- Avec `map`, le résultat affiché est l'objet source, souvent une entité, et non le DTO de sortie.
- Un controller qui retourne une `Response` n'a pas de résultat à afficher : le panneau l'indique.
- Le résultat peut contenir des données sensibles, comme le hash du mot de passe d'une entité, écrites dans le stockage du profiler. Comme le reste du profiler, ne l'activez jamais en production.

La conception est décrite dans l'[ADR 0016](../../adr/0016-web-profiler-panel.md).

[profiler]: https://symfony.com/doc/current/profiler.html
