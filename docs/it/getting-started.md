---
title: Per iniziare
description: Installa Ostrel e crea una prima API.
source_blob: b883c1bb1c90
---

Questa pagina installa Ostrel in un'applicazione Symfony, poi genera l'API di un'entità Doctrine.

## Requisiti

- PHP 8.4.28 o superiore sul ramo 8.4, 8.5.13 o superiore sul ramo 8.5, oppure PHP 8.6
- Symfony 8.2
- Doctrine ORM 3.7 o superiore, solo per generare un'API CRUD e per usare il bridge Doctrine

## Installazione

Ostrel ha un proprio repository di recipe [Symfony Flex][flex]. Dichiaralo una sola volta nel `composer.json` della tua applicazione:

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

Poi installa il pacchetto:

```bash
composer require ostrel-php/ostrel
```

La recipe registra il bundle e crea `config/packages/ostrel.yaml` e `config/routes/ostrel.yaml`.

### Senza Flex

Registra `Ostrel\OstrelBundle` in `config/bundles.php` e importa le rotte dichiarate sui DTO[^dto]:

```yaml
# config/routes/ostrel.yaml
ostrel_dto_routes:
    resource: ostrel.dto_routes
```

## Una prima API

Installa Doctrine e MakerBundle, poi crea un'entità:

```bash
composer require symfony/orm-pack
composer require --dev symfony/maker-bundle

php bin/console make:entity Book
```

Genera la sua API:

```bash
php bin/console ostrel:make:crud Book --path=/books
```

Il comando crea un controller, i DTO e il filtro della lista:

| File | Ruolo |
|---|---|
| `src/Controller/BookController.php` | Le sei operazioni |
| `src/Dto/Book/CreateBook.php`, `ReplaceBook.php`, `UpdateBook.php` | Ciò che i client inviano |
| `src/Dto/Book/BookView.php` | Ciò che i client ricevono |
| `src/Filter/BookFilter.php` | I filtri della lista |

Una volta creato il database, l'API è pronta:

| Richiesta | Operazione |
|---|---|
| `GET /books?sort=-id&page=2` | Elenco, filtrato, ordinato e paginato |
| `GET /books/1` | Lettura |
| `POST /books` | Creazione |
| `PUT /books/1` | Sostituzione |
| `PATCH /books/1` | Modifica di alcuni campi |
| `DELETE /books/1` | Eliminazione |

:::caution
I DTO generati contengono tutte le proprietà dell'entità. Rimuovi quelle che i client non devono leggere né scrivere, e proteggi le rotte: non viene generato alcun controllo di accesso.
:::

Il codice appartiene alla tua applicazione: modificalo come preferisci. Le ragioni di questa scelta sono nei [documenti di progettazione](../architecture.md).

## Prossimi passi

- [Rotte e controller](guides/routing.md): scrivi tu stesso le rotte.
- [Collezioni](guides/collections.md): paginazione, ordinamento e filtri.
- [Liste con il bridge](doctrine/lists.md): modifica i filtri della lista generata.
- [Configurazione](configuration.md): tutte le opzioni del bundle.

[^dto]: Data Transfer Object: un oggetto semplice che trasporta dati tra HTTP e l'applicazione.

[flex]: https://symfony.com/doc/current/setup/flex.html
