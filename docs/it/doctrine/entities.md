---
title: Entità nelle rotte
description: Caricare l'entità di una rotta dal suo percorso, e tenerla fuori dalle risposte.
source_blob: 056d50aa163c
---

Ostrel funziona con qualsiasi sorgente di dati. Con Doctrine ORM 3.7 o superiore e DoctrineBundle 3, aggiunge un bridge: strumenti per le [liste](lists.md), e alcune correzioni al modo in cui Symfony carica le entità. Il bridge si attiva non appena DoctrineBundle è registrato, senza nulla da configurare.

```bash
composer require symfony/orm-pack
```

## Caricare l'entità di una rotta

Symfony carica dal percorso l'entità tipizzata su un argomento. `{id:book}` legge l'argomento `book` tramite il suo campo `id`:

```php
use App\Entity\Book;
use Ostrel\Attribute\Get;
use Ostrel\Attribute\Patch;

#[Get('/books/{id:book<\d+>}')]
public function show(Book $book): BookView
{
    return $this->objectMapper->map($book, BookView::class);
}

#[Patch('/books/{id:book<\d+>}')]
public function update(Book $book, #[MapRequestPayload] UpdateBook $input): BookView
{
    $this->objectMapper->map($input, $book);
    $this->entityManager->flush();

    return $this->objectMapper->map($book, BookView::class);
}
```

- La firma dice cosa viene caricato: `Book $book` è una query, eseguita prima del metodo. Un altro campo dell'entità funziona allo stesso modo: `{slug:book}`.
- Un identificativo sconosciuto produce un problema `404`, prima che il payload venga validato.
- Nulla viene salvato implicitamente: il metodo chiama `flush()`.
- Lo stesso vale per gli handler delle [rotte sui DTO](../guides/dto-routes.md).

Per gli altri casi, come più campi o un metodo del repository con delle join, usa l'attributo [`#[MapEntity]`][map-entity] di Symfony. Per eseguire tu stesso la query, tipizza invece l'argomento come `int $id`.

### Cosa aggiunge il bridge

- **Nessun `500` su un valore malformato.** PostgreSQL si rifiuta di confrontare alcuni valori con una colonna, come un numero troppo grande per una colonna intera o un UUID malformato: Symfony risponde allora `500`. Sulle rotte Ostrel, questi valori producono un problema `404`, come un identificativo sconosciuto. Vengono tradotti solo gli errori del database causati dal valore.
- **OpenAPI.** Le variabili del percorso ricevono il tipo della proprietà corrispondente dell'entità, e l'operazione descrive la sua risposta `404`. Vedi [OpenAPI](../guides/openapi.md).

## Le entità restano fuori dalle risposte

Serializzare un'entità su una rotta Ostrel fallisce sempre, in ogni ambiente:

```json
{
    "type": "about:blank",
    "title": "Internal Server Error",
    "status": 500,
    "detail": "The Doctrine entity \"App\\Entity\\Book\" cannot be serialized by an Ostrel route. Return an output DTO, or declare one with #[Serialize(map: ...)].",
    "instance": "urn:uuid:ea2f6d00-033f-42d7-bea4-408d18959eae"
}
```

Il `detail` qui sopra viene mostrato in modalità debug; in produzione, i client vedono solo `Internal Server Error`. Restituisci invece un DTO di output, costruito con ObjectMapper come sopra o con l'opzione `map` di `#[Serialize]`: vedi [Risposte e formati](../guides/responses.md#dto-di-output).

Con DoctrineBundle, la protezione legge i metadati di Doctrine: copre le entità mappate con attributi, XML o PHP, e i proxy delle entità lazy.

## Generare il codice

`ostrel:make:crud` scrive un controller, i DTO e il filtro di un'entità, usando i meccanismi di questa pagina e le [liste](lists.md) del bridge. Vedi [Comandi maker](../tools/maker.md).

La progettazione è descritta nell'[ADR 0019](../../adr/0019-doctrine-bridge.md).

[map-entity]: https://symfony.com/doc/current/doctrine.html
