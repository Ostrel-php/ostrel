---
title: Runtimes et mode worker
description: Exécuter Ostrel sur php-fpm ou FrankenPHP, y compris en mode worker.
source_blob: 0ef766b2090c
---

Ostrel fonctionne sur les runtimes Symfony habituels, sans rien à configurer :

- php-fpm derrière nginx, ou tout autre serveur web ;
- [FrankenPHP][frankenphp], en mode classique ;
- FrankenPHP en [mode worker][worker], où l'application reste en mémoire entre les requêtes.

Chaque runtime est testé à chaque changement, avec PHP 8.4, 8.5 et 8.6.

## Mode worker

En mode worker, le kernel démarre une seule fois et traite de nombreuses requêtes : aucun coût de démarrage par requête, mais une valeur gardée en mémoire par une requête peut être vue par la suivante. Symfony Runtime détecte lui-même le mode worker. Avec l'image officielle de FrankenPHP, démarrez le worker avec :

```bash
FRANKENPHP_CONFIG="worker ./public/index.php"
```

Symfony réinitialise les services tagués `kernel.reset` entre deux requêtes.

### Ce qu'Ostrel garantit

Ostrel ne conserve rien d'une requête à l'autre : format négocié, code de statut, identifiant de corrélation, liens de pagination, ordre de tri, périmètre des erreurs et données du profiler appartiennent tous à leur requête. Trois vérifications le garantissent :

- des scénarios qui envoient des requêtes successives au même kernel, et vérifient qu'aucune n'hérite de la précédente ;
- un test qui inspecte chaque service Ostrel : une propriété qui peut changer n'est autorisée que dans un service réinitialisé entre les requêtes ;
- l'application sandbox, servie en mode worker en CI, qui reçoit des requêtes alternées (erreur et succès, XML et JSON, listes filtrées et non filtrées).

Le document OpenAPI est construit une seule fois, au préchauffage du cache, et partagé par toutes les requêtes.

### Votre propre code

Les mêmes règles s'appliquent à vos services :

- gardez des services sans état : aucune propriété écrite pendant une requête ;
- un service qui doit garder une valeur le temps d'une requête implémente `Symfony\Contracts\Service\ResetInterface`, et la vide dans `reset()` ;
- une propriété statique peut mettre en cache ce qui découle du code, comme la réflexion, jamais des données d'une requête.

Les controllers et les handlers sont aussi des services : écrivez le résultat d'une requête dans une variable locale, jamais dans une propriété.

La conception est décrite dans l'[ADR 0004](../../adr/0004-dual-runtime.md).

[frankenphp]: https://frankenphp.dev/
[worker]: https://frankenphp.dev/docs/worker/
