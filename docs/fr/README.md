<!-- source_blob: 10edbaa325ef -->
<h1 align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="../assets/logo-dark.svg">
    <img src="../assets/logo.svg" alt="Ostrel" width="480">
  </picture>
</h1>

[English][en] | **Français** | [Español][es] | [Italiano][it] | [Deutsch][de] | [Português (Brasil)][pt-br]

Ostrel est un framework d'API léger construit sur [Symfony][symfony]. Il se situe entre [FOSRestBundle][fosrest] et [API Platform][apiplatform] : vos controllers restent explicites et écrits à la main, et Ostrel fournit l'outillage autour.

> **Statut :** Ostrel en est à ses versions 0.x. Il est utilisable, mais son API peut changer entre deux versions mineures : lisez le [changelog][changelog] avant toute mise à jour.

## Pourquoi Ostrel ?

- **Explicite :** le controller est le véritable point d'entrée de chaque requête. Aucune couche cachée entre la requête HTTP et votre code.
- **De la génération de code plutôt que de la magie au runtime :** les commandes de scaffolding génèrent du PHP simple et lisible, qui vous appartient.
- **DTO[^dto] d'abord :** les entités ne sont jamais exposées directement.
- **Construit sur Symfony :** Ostrel réutilise les composants Symfony et n'ajoute que ce qui manque.
- **PHP moderne :** écrit pour PHP 8.4, avec le même comportement sur PHP 8.5 et 8.6.
- **Indépendant du runtime :** fonctionne avec [FrankenPHP][frankenphp] (y compris en mode worker) et avec php-fpm + nginx.

## Fonctionnalités

- Attributs par verbe HTTP (`#[Get]`, `#[GetList]`, `#[Post]`, `#[Put]`, `#[Patch]`, `#[Delete]`) en complément du `#[Route]` de Symfony
- Routes déclarées sur les DTO d'entrée, chacune traitée par un handler explicite
- Sérialisation automatique des objets retournés, en JSON ou en XML selon l'en-tête `Accept`
- Réponses d'erreur conformes à la [RFC 9457][rfc9457] (Problem Details)
- Pagination, filtrage et tri des collections
- Mises à jour partielles avec `PATCH`, où un champ absent est distinct de `null`
- Document [OpenAPI 3.1][openapi] généré à partir de votre code
- Commandes maker pour les controllers, les DTO, les filtres, les handlers et des API CRUD complètes
- Panneau dans le Web Profiler
- Bridge Doctrine optionnel : filtres, tri et pagination d'un `QueryBuilder`

## Un aperçu

```php
#[Route('/books')]
final readonly class BookController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ObjectMapperInterface $objectMapper,
    ) {
    }

    #[Get('/{id:book}')]
    public function show(Book $book): BookView
    {
        return $this->objectMapper->map($book, BookView::class);
    }

    #[Post('', status: 201)]
    public function create(#[MapRequestPayload] CreateBook $input): BookView
    {
        $book = $this->objectMapper->map($input, Book::class);
        $this->entityManager->persist($book);
        $this->entityManager->flush();

        return $this->objectMapper->map($book, BookView::class);
    }
}
```

## Prérequis

- PHP 8.4.28 ou supérieur sur la branche 8.4, 8.5.13 ou supérieur sur la branche 8.5, ou PHP 8.6
- Symfony 8.2
- Doctrine ORM 3.7 ou supérieur, uniquement pour le bridge Doctrine et `ostrel:make:crud`

## Installation

Installez Ostrel avec [Symfony Flex][flex] : déclarez une fois le dépôt de recipes d'Ostrel dans le `composer.json` de votre application, puis installez le paquet.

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

```bash
composer require ostrel-php/ostrel
```

La recipe enregistre le bundle, crée `config/packages/ostrel.yaml` avec la configuration par défaut et importe les routes déclarées sur les DTO. Ostrel a son propre dépôt de recipes, car les recipes contribuées de Symfony n'acceptent que les paquets sous licence MIT ou BSD.

Sans Flex, enregistrez `Ostrel\OstrelBundle` dans `config/bundles.php` et importez les routes déclarées sur les DTO :

```yaml
# config/routes/ostrel.yaml
ostrel_dto_routes:
    resource: ostrel.dto_routes
```

### Configuration

Toutes les fonctionnalités sont activées par défaut. La couche de vue, les réponses d'erreur et la génération OpenAPI peuvent chacune être désactivées :

```yaml
# config/packages/ostrel.yaml
ostrel:
    errors: false
```

`bin/console config:dump-reference ostrel` liste toutes les options avec leur valeur par défaut.

## Démarrage rapide

Générez l'API d'une entité Doctrine :

```bash
composer require symfony/orm-pack
composer require --dev symfony/maker-bundle

php bin/console make:entity Book
php bin/console ostrel:make:crud Book --path=/books
```

Une fois la base de données créée, `/books` permet de lister, lire, créer, remplacer, modifier partiellement et supprimer. Le code généré vous appartient : retirez des DTO les propriétés que les clients ne doivent ni lire ni écrire, et protégez les routes.

| Commande | Rôle |
|---|---|
| `ostrel:make:crud` | API complète d'une entité Doctrine |
| `ostrel:make:controller` | Controller avec une route Ostrel |
| `ostrel:make:dto` | DTO d'entrée ou de sortie |
| `ostrel:make:filter` | Filtre d'une collection |
| `ostrel:make:handler` | Handler d'une route déclarée sur un DTO |
| `ostrel:openapi:dump` | Document OpenAPI, en JSON ou en YAML |

### Listes Doctrine

Avec DoctrineBundle, deux services traduisent en requête le filtre, le tri et la page demandés par le client :

```php
final readonly class BookFilter
{
    public function __construct(
        #[FilterBy(FilterOperator::Contains)]
        public ?string $title = null,
        public ?int $year = null,
    ) {
    }
}

#[GetList('/books', sortable: ['title', 'year'], defaultSort: 'title')]
public function list(Pagination $pagination, Sort $sort, #[MapFilter] BookFilter $filter = new BookFilter()): Page
{
    $query = $this->books->createQueryBuilder('b');
    $this->queryFilter->apply($query, $filter);

    return $this->queryPaginator->paginate($query, $pagination, $sort, BookView::class);
}
```

`GET /books?title=dune&sort=-year&page=2` fonctionne alors comme attendu. Rien n'est appliqué implicitement : la requête reste la vôtre, avec ses propres jointures et conditions.

## Documentation

Les guides et la référence de configuration sont sur le [site de documentation][site].

Les documents de conception sont disponibles en anglais uniquement.

- [Architecture][architecture]
- [Roadmap][roadmap]
- [Changelog][changelog]
- [Architecture Decision Records][adr]

## Licence

Ostrel est distribué sous [Mozilla Public License 2.0][license] (MPL-2.0).

[^dto]: Data Transfer Object : un objet simple qui transporte des données entre HTTP et l'application.

[en]: ../../README.md
[es]: ../es/README.md
[it]: ../it/README.md
[de]: ../de/README.md
[pt-br]: ../pt-br/README.md
[symfony]: https://symfony.com/
[fosrest]: https://github.com/FriendsOfSymfony/FOSRestBundle
[apiplatform]: https://api-platform.com/
[frankenphp]: https://frankenphp.dev/
[rfc9457]: https://www.rfc-editor.org/rfc/rfc9457
[openapi]: https://spec.openapis.org/oas/v3.1.2.html
[flex]: https://symfony.com/doc/current/setup/flex.html
[site]: https://ostrel-php.github.io/ostrel/
[architecture]: ../architecture.md
[roadmap]: ../roadmap.md
[adr]: ../adr/
[changelog]: ../../CHANGELOG.md
[license]: ../../LICENSE
