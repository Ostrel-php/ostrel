---
title: Comandi maker
description: Generare controller, DTO, filtri, handler e API CRUD complete.
source_blob: fa1a66d86a53
---

Ostrel genera PHP semplice che appartiene alla tua applicazione: nessuna classe base, nulla di generato a runtime. I comandi si basano su [MakerBundle][maker-bundle], ed esistono solo quando è installato:

```bash
composer require --dev symfony/maker-bundle
```

| Comando | Genera |
|---|---|
| `ostrel:make:crud` | Tutte le classi che espongono un'entità Doctrine |
| `ostrel:make:controller` | Un controller con una rotta Ostrel |
| `ostrel:make:dto` | Un DTO di input, parziale o di output |
| `ostrel:make:filter` | Il DTO di filtro di una collezione |
| `ostrel:make:handler` | Un handler, e la sua rotta su un DTO di input |

Esegui un comando senza argomenti per rispondere alle sue domande una alla volta. Un file esistente non viene mai sovrascritto.

## `ostrel:make:crud`

Espone un'entità Doctrine tramite sei operazioni:

```bash
php bin/console ostrel:make:crud Book --path=/books
```

| Operazione | Rotta | Successo |
|---|---|---|
| Elenco, filtrato, ordinato e paginato | `#[GetList('')]` | `200` |
| Lettura | `#[Get('/{id:book<\d+>}')]` | `200` |
| Creazione | `#[Post('', status: 201)]` | `201` |
| Sostituzione | `#[Put('/{id:book<\d+>}')]` | `200` |
| Aggiornamento parziale | `#[Patch('/{id:book<\d+>}')]` | `200` |
| Eliminazione | `#[Delete('/{id:book<\d+>}')]` | `204` |

I file:

```
src/Controller/BookController.php
src/Dto/Book/CreateBook.php
src/Dto/Book/ReplaceBook.php
src/Dto/Book/UpdateBook.php
src/Dto/Book/BookView.php
src/Filter/BookFilter.php
```

Il controller usa Doctrine e il [bridge Doctrine](../doctrine/lists.md): l'entità viene caricata dal percorso, ObjectMapper copia i valori tra l'entità e i DTO, e la lista passa per `QueryFilter` e `QueryPaginator`. Ecco la sua lista:

```php
/**
 * @return Page<BookView>
 */
#[GetList('', sortable: ['id', 'title', 'year', 'subtitle'], defaultSort: 'id')]
public function list(Pagination $pagination, Sort $sort, #[MapFilter] BookFilter $filter = new BookFilter()): Page
{
    $query = $this->entityManager->createQueryBuilder()->select('e')->from(Book::class, 'e');
    $this->queryFilter->apply($query, $filter);

    return $this->queryPaginator->paginate($query, $pagination, $sort, BookView::class);
}
```

- I campi provengono dall'entità. L'identificativo è presente solo nel DTO di output, e la colonna Doctrine decide se un campo è obbligatorio; la sua lunghezza produce un vincolo `Length`.
- Il payload `UpdateBook` segue le regole degli [aggiornamenti parziali](../guides/partial-updates.md).
- La lista filtra per uguaglianza, e ordina su tutte le colonne tranne quelle JSON. Cambia gli operatori con `#[FilterBy]`.
- Le associazioni non vengono ancora generate: il comando elenca le proprietà che ha saltato.
- Le entità con un identificativo composito, o identificate da un'associazione, vengono rifiutate.

:::caution
I DTO contengono tutte le proprietà dell'entità. Rimuovi quelle che i client non devono leggere né scrivere, e proteggi le rotte: non viene generato alcun controllo di accesso.
:::

### `--pagination=cursor`

Pagina la lista per cursore invece che per numero di pagina (vedi [Paginazione per cursore](../guides/collections.md#paginazione-per-cursore)):

```bash
php bin/console ostrel:make:crud Book --pagination=cursor
```

La lista riceve allora una `CursorPagination`, restituisce una `CursorPage` e chiama `paginateByCursor()`. I campi nullable non sono ordinabili: le righe in cui un campo ordinato è `NULL` verrebbero saltate.

### `--api-version`

Serve le rotte in una [versione dell'API](../guides/versioning.md): il controller e i DTO che dichiarano rotte ricevono `#[ApiVersion]`.

```bash
php bin/console ostrel:make:crud Book --api-version=2
```

### `--style=dto`

Dichiara le rotte sui DTO di input, con un handler per rotta (vedi [Rotte sui DTO](../guides/dto-routes.md)):

```bash
php bin/console ostrel:make:crud Book --style=dto --path=/books
```

```
src/Controller/BookController.php          Read and delete, which have no input DTO
src/Dto/Book/CreateBook.php                #[Post] route
src/Dto/Book/ReplaceBook.php               #[Put] route
src/Dto/Book/UpdateBook.php                #[Patch] route
src/Dto/Book/BookView.php
src/Filter/BookFilter.php                  #[GetList] route
src/Handler/Book/CreateBookHandler.php
src/Handler/Book/ListBookHandler.php
src/Handler/Book/ReplaceBookHandler.php
src/Handler/Book/UpdateBookHandler.php
```

## `ostrel:make:dto`

```bash
php bin/console ostrel:make:dto Book\\CreateBook --from=Book
php bin/console ostrel:make:dto Book\\UpdateBook --type=partial --from=Book
php bin/console ostrel:make:dto Book\\BookView --type=output --from=Book
```

| Opzione | Significato |
|---|---|
| `--type` | `input`, il valore predefinito, con i vincoli implicati dai suoi tipi; `partial`, il payload di una [richiesta `PATCH`](../guides/partial-updates.md); `output`, restituito ai client |
| `--from` | Classe di cui vengono copiate le proprietà, come un'entità. È accettato il nome breve di un'entità. Senza questa opzione, i campi vengono chiesti uno alla volta |

Sono supportati scalari, array, date, enum con valore (backed enum) e UID di Symfony. Le altre proprietà vengono saltate ed elencate.

## `ostrel:make:filter`

```bash
php bin/console ostrel:make:filter Book --from=Book
```

Scrive `src/Filter/BookFilter.php`. Ogni proprietà è facoltativa, e i nomi riservati alla paginazione e all'ordinamento vengono rifiutati.

## `ostrel:make:handler`

Scrive l'handler di un DTO di input o di un filtro esistente, e ne dichiara la rotta sul DTO:

```bash
php bin/console ostrel:make:handler Book\\PublishBook --method=post --path=/books/{id}/publish
```

```php
#[Post('/books/{id}/publish', handler: PublishBookHandler::class, status: 201)]
final readonly class PublishBook
{
    // ...
}

final readonly class PublishBookHandler
{
    public function __invoke(string $id, #[MapRequestPayload] PublishBook $input): void
    {
        // TODO: use the input, and return an output DTO
    }
}
```

La rotta viene dedotta dal nome del DTO, e si modifica con le opzioni:

| DTO | Rotta | Handler |
|---|---|---|
| `Book\ReplaceBook` | `#[Put('/book/{id}')]` | `Book\ReplaceBookHandler` |
| `Book\UpdateBook` | `#[Patch('/book/{id}')]` | `Book\UpdateBookHandler` |
| `BookFilter` | `#[GetList('/book')]` | `Book\ListBookHandler` |
| Gli altri, come `Book\CreateBook` | `#[Post('/book', status: 201)]` | `Book\CreateBookHandler` |

| Opzione | Significato |
|---|---|
| `--method` | `post`, `put`, `patch` o `get-list` |
| `--path` | Percorso della rotta |
| `--name` | Nome dell'handler |

Al DTO vengono aggiunti solo l'attributo e i relativi import: il resto del file mantiene la propria formattazione.

## `ostrel:make:controller`

```bash
php bin/console ostrel:make:controller Author
php bin/console ostrel:make:controller Author --invokable
```

Scrive un controller con una rotta `#[Get]` che restituisce un array di esempio, da sostituire con un DTO di output. `--invokable` scrive un unico metodo `__invoke()`.

## Dopo la generazione

Il codice appartiene alla tua applicazione: modificalo liberamente. Non segue le versioni successive di Ostrel: il [changelog][changelog] elenca le modifiche del codice generato, da applicare a mano quando le desideri.

La progettazione è descritta nell'[ADR 0017](../../adr/0017-maker.md).

[maker-bundle]: https://symfony.com/bundles/SymfonyMakerBundle/current/index.html
[changelog]: https://github.com/Ostrel-php/ostrel/blob/main/CHANGELOG.md
