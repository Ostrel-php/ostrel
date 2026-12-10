---
title: Démarrage
description: Installer Ostrel et créer une première API.
source_blob: b883c1bb1c90
---

Cette page installe Ostrel dans une application Symfony, puis génère l'API d'une entité Doctrine.

## Prérequis

- PHP 8.4.28 ou supérieur sur la branche 8.4, 8.5.13 ou supérieur sur la branche 8.5, ou PHP 8.6
- Symfony 8.2
- Doctrine ORM 3.7 ou supérieur, uniquement pour générer une API CRUD et pour utiliser le bridge Doctrine

## Installation

Ostrel a son propre dépôt de recipes [Symfony Flex][flex]. Déclarez-le une fois dans le `composer.json` de votre application :

```json
{
    "extra": {
        "symfony": {
            "endpoint": [
                "https://api.github.com/repos/Ostrel-php/recipes/contents/index.json",
                "flex://defaults"
            ]
        }
    }
}
```

Installez ensuite le paquet :

```bash
composer require ostrel-php/ostrel
```

La recipe enregistre le bundle, et crée `config/packages/ostrel.yaml` et `config/routes/ostrel.yaml`.

### Sans Flex

Enregistrez `Ostrel\OstrelBundle` dans `config/bundles.php`, et importez les routes déclarées sur les DTO[^dto] :

```yaml
# config/routes/ostrel.yaml
ostrel_dto_routes:
    resource: ostrel.dto_routes
```

## Une première API

Installez Doctrine et MakerBundle, puis créez une entité :

```bash
composer require symfony/orm-pack
composer require --dev symfony/maker-bundle

php bin/console make:entity Book
```

Générez son API :

```bash
php bin/console ostrel:make:crud Book --path=/books
```

La commande crée un controller, les DTO et le filtre de la liste :

| Fichier | Rôle |
|---|---|
| `src/Controller/BookController.php` | Les six opérations |
| `src/Dto/Book/CreateBook.php`, `ReplaceBook.php`, `UpdateBook.php` | Ce que les clients envoient |
| `src/Dto/Book/BookView.php` | Ce que les clients reçoivent |
| `src/Filter/BookFilter.php` | Les filtres de la liste |

Une fois la base de données créée, l'API est prête :

| Requête | Opération |
|---|---|
| `GET /books?sort=-id&page=2` | Lister, avec filtre, tri et pagination |
| `GET /books/1` | Lire |
| `POST /books` | Créer |
| `PUT /books/1` | Remplacer |
| `PATCH /books/1` | Modifier certains champs |
| `DELETE /books/1` | Supprimer |

:::caution
Les DTO générés contiennent toutes les propriétés de l'entité. Retirez celles que les clients ne doivent ni lire ni écrire, et protégez les routes : aucun contrôle d'accès n'est généré.
:::

Le code appartient à votre application : modifiez-le comme vous le souhaitez. Les raisons de ce choix sont expliquées dans les [documents de conception](../architecture.md).

## Pour aller plus loin

- [Routes et controllers](guides/routing.md) : écrire les routes vous-même.
- [Collections](guides/collections.md) : pagination, tri et filtres.
- [Listes avec le bridge](doctrine/lists.md) : modifier les filtres de la liste générée.
- [Configuration](configuration.md) : toutes les options du bundle.

[^dto]: Data Transfer Object : un objet simple qui transporte des données entre HTTP et l'application.

[flex]: https://symfony.com/doc/current/setup/flex.html
