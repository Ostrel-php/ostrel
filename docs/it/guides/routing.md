---
title: Rotte e controller
description: Dichiarare le rotte di un'API con un attributo per ogni metodo HTTP.
source_blob: 1cef675e239a
---

Un controller Ostrel è un controller Symfony. Le sue rotte si dichiarano con un attributo per ogni metodo HTTP, dal namespace `Ostrel\Attribute`: `#[Get]`, `#[GetList]`, `#[Post]`, `#[Put]`, `#[Patch]` e `#[Delete]`.

```php
namespace App\Controller;

use App\Dto\Book\BookView;
use App\Dto\Book\CreateBook;
use App\Exception\BookNotFound;
use App\Repository\BookRepository;
use Ostrel\Attribute\Delete;
use Ostrel\Attribute\Get;
use Ostrel\Attribute\Post;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/books')]
final readonly class BookController
{
    public function __construct(private BookRepository $books)
    {
    }

    #[Get('/{id}', requirements: ['id' => '\d+'])]
    public function show(int $id): BookView
    {
        $book = $this->books->find($id) ?? throw new BookNotFound($id);

        return BookView::from($book);
    }

    #[Post('', status: 201)]
    public function create(#[MapRequestPayload] CreateBook $input): BookView
    {
        $book = $this->books->add($input->title, $input->author);

        return BookView::from($book);
    }

    #[Delete('/{id}')]
    public function delete(int $id): void
    {
        $this->books->remove($id);
    }
}
```

| Richiesta | Risposta |
|---|---|
| `GET /books/1` | `200`, il libro |
| `POST /books` | `201`, il nuovo libro |
| `DELETE /books/1` | `204`, nessun contenuto |

## Gli attributi

Ogni attributo estende l'attributo [`#[Route]`][symfony-routing] di Symfony e ne fissa il metodo HTTP. Accetta gli stessi argomenti, tranne `methods`: `name`, `requirements`, `defaults`, `condition`, `priority` e gli altri funzionano come in Symfony.

Ostrel aggiunge due argomenti:

| Argomento | Significato |
|---|---|
| `status` | Codice di stato della risposta, vedi [Risposte e formati](responses.md) |
| `handler` | Classe invocabile che gestisce una rotta dichiarata su un DTO, vedi [Rotte sui DTO](dto-routes.md) |

`#[GetList]` dichiara una rotta che restituisce una collezione, con argomenti propri per la paginazione e l'ordinamento: vedi [Collezioni](collections.md).

L'attributo `#[Route]` di Symfony continua a funzionare, e i due possono essere combinati. Nell'esempio sopra, `#[Route('/books')]` sulla classe fa da prefisso a ogni percorso. Una rotta dichiarata soltanto con `#[Route]` mantiene il comportamento di Symfony: il suo controller restituisce una `Response`, oppure usa l'attributo `#[Serialize]` di Symfony.

## Argomenti del controller

Gli argomenti vengono risolti da Symfony, come in qualsiasi controller:

- i parametri del percorso (`int $id`), con il tipo dell'argomento;
- il payload della richiesta, mappato su un DTO[^dto] e validato da [`#[MapRequestPayload]`][symfony-mapping];
- la query string, mappata da `#[MapQueryString]`, o da `#[MapFilter]` su una lista;
- le entità Doctrine caricate dal percorso (`Book $book`), vedi [Entità nelle rotte](../doctrine/entities.md).

Ostrel aggiunge gli argomenti `Pagination` e `Sort` delle rotte di collezione.

## Cosa restituisce il controller

Il controller restituisce un oggetto, un array o `null`. Ostrel lo serializza nel formato richiesto dal client: nessuna `Response` da costruire. Una `Response` restituita dal controller viene inviata invariata.

Le entità non vengono mai serializzate: restituisci un DTO di output, come `BookView` sopra. [Risposte e formati](responses.md) descrive le regole in dettaglio.

## Errori

Un'eccezione lanciata dal controller diventa un problema [RFC 9457][rfc9457]. Nell'esempio, `BookNotFound` dichiara il proprio stato e il proprio tipo di problema con `#[Problem]`:

```json
{
    "type": "https://api.example.com/problems/book-not-found",
    "title": "Book not found",
    "status": 404,
    "detail": "No book has the identifier 99.",
    "instance": "urn:uuid:25dfd9e2-c237-487e-ab38-0e56081d261e",
    "bookId": 99
}
```

Vedi [Errori](errors.md).

La progettazione degli attributi è descritta nell'[ADR 0005](../../adr/0005-routing-attributes.md).

[^dto]: Data Transfer Object: un oggetto semplice che trasporta dati tra HTTP e l'applicazione.

[symfony-routing]: https://symfony.com/doc/current/routing.html
[symfony-mapping]: https://symfony.com/doc/current/controller.html#automatic-mapping-of-the-request
[rfc9457]: https://www.rfc-editor.org/rfc/rfc9457
