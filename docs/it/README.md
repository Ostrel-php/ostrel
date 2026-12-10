<!-- source_blob: 10edbaa325ef -->
<h1 align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="../assets/logo-dark.svg">
    <img src="../assets/logo.svg" alt="Ostrel" width="480">
  </picture>
</h1>

[English][en] | [Français][fr] | [Español][es] | **Italiano** | [Deutsch][de] | [Português (Brasil)][pt-br]

Ostrel è un framework per API leggero basato su [Symfony][symfony]. Si colloca tra [FOSRestBundle][fosrest] e [API Platform][apiplatform]: i tuoi controller restano espliciti e scritti a mano, mentre Ostrel fornisce gli strumenti che li circondano.

> **Stato:** Ostrel è nelle sue versioni 0.x. È utilizzabile, ma la sua API può cambiare tra due versioni minori: leggi il [changelog][changelog] prima di aggiornare.

## Perché Ostrel?

- **Esplicito:** il controller è il vero punto di ingresso di ogni richiesta. Nessuno strato nascosto tra la richiesta HTTP e il tuo codice.
- **Generazione di codice invece di magia a runtime:** i comandi di scaffolding generano PHP semplice e leggibile, che ti appartiene.
- **DTO[^dto] prima di tutto:** le entità non vengono mai esposte direttamente.
- **Basato su Symfony:** Ostrel riutilizza i componenti di Symfony e aggiunge solo ciò che manca.
- **PHP moderno:** scritto per PHP 8.4, con lo stesso comportamento su PHP 8.5 e 8.6.
- **Indipendente dal runtime:** funziona con [FrankenPHP][frankenphp] (inclusa la modalità worker) e con php-fpm + nginx.

## Funzionalità

- Attributi per verbo HTTP (`#[Get]`, `#[GetList]`, `#[Post]`, `#[Put]`, `#[Patch]`, `#[Delete]`) accanto al `#[Route]` di Symfony
- Rotte dichiarate sui DTO di input, ciascuna gestita da un handler esplicito
- Serializzazione automatica degli oggetti restituiti, in JSON o XML in base all'header `Accept`
- Risposte di errore conformi alla [RFC 9457][rfc9457] (Problem Details)
- Paginazione, filtri e ordinamento delle collezioni
- Aggiornamenti parziali con `PATCH`, dove un campo assente è diverso da `null`
- Documento [OpenAPI 3.1][openapi] generato dal tuo codice
- Comandi maker per controller, DTO, filtri, handler e API CRUD complete
- Pannello nel Web Profiler
- Bridge Doctrine opzionale: filtri, ordinamento e paginazione di un `QueryBuilder`

## Uno sguardo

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

## Requisiti

- PHP 8.4.28 o superiore sul ramo 8.4, 8.5.13 o superiore sul ramo 8.5, oppure PHP 8.6
- Symfony 8.2
- Doctrine ORM 3.7 o superiore, solo per il bridge Doctrine e `ostrel:make:crud`

## Installazione

Installa Ostrel con [Symfony Flex][flex]: dichiara una sola volta il repository di recipe di Ostrel nel `composer.json` della tua applicazione, poi installa il pacchetto.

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

La recipe registra il bundle, crea `config/packages/ostrel.yaml` con la configurazione predefinita e importa le rotte dichiarate sui DTO. Ostrel ha un proprio repository di recipe perché le recipe contribuite di Symfony accettano solo pacchetti con licenza MIT o BSD.

Senza Flex, registra `Ostrel\OstrelBundle` in `config/bundles.php` e importa le rotte dichiarate sui DTO:

```yaml
# config/routes/ostrel.yaml
ostrel_dto_routes:
    resource: ostrel.dto_routes
```

### Configurazione

Tutte le funzionalità sono attive per impostazione predefinita. Il livello di vista, le risposte di errore e la generazione OpenAPI possono essere disattivati singolarmente:

```yaml
# config/packages/ostrel.yaml
ostrel:
    errors: false
```

`bin/console config:dump-reference ostrel` elenca tutte le opzioni con il loro valore predefinito.

## Guida rapida

Genera l'API di un'entità Doctrine:

```bash
composer require symfony/orm-pack
composer require --dev symfony/maker-bundle

php bin/console make:entity Book
php bin/console ostrel:make:crud Book --path=/books
```

Una volta creato il database, `/books` permette di elencare, leggere, creare, sostituire, modificare parzialmente ed eliminare. Il codice generato ti appartiene: rimuovi dai DTO le proprietà che i client non devono leggere né scrivere, e proteggi le rotte.

| Comando | Scopo |
|---|---|
| `ostrel:make:crud` | API completa di un'entità Doctrine |
| `ostrel:make:controller` | Controller con una rotta Ostrel |
| `ostrel:make:dto` | DTO di input o di output |
| `ostrel:make:filter` | Filtro di una collezione |
| `ostrel:make:handler` | Handler di una rotta dichiarata su un DTO |
| `ostrel:openapi:dump` | Documento OpenAPI, in JSON o YAML |

### Liste con Doctrine

Con DoctrineBundle, due servizi trasformano in una query il filtro, l'ordinamento e la pagina richiesti dal client:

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

`GET /books?title=dune&sort=-year&page=2` funziona quindi come previsto. Nulla viene applicato implicitamente: la query resta tua, con le proprie join e condizioni.

## Documentazione

Le guide e il riferimento della configurazione sono sul [sito di documentazione][site].

I documenti di progettazione sono disponibili solo in inglese.

- [Architettura][architecture]
- [Roadmap][roadmap]
- [Changelog][changelog]
- [Architecture Decision Records][adr]

## Licenza

Ostrel è distribuito con licenza [Mozilla Public License 2.0][license] (MPL-2.0).

[^dto]: Data Transfer Object: un oggetto semplice che trasporta dati tra HTTP e l'applicazione.

[en]: ../../README.md
[fr]: ../fr/README.md
[es]: ../es/README.md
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
