---
title: Routen und Controller
description: Die Routen einer API mit einem Attribut pro HTTP-Methode deklarieren.
source_blob: 1cef675e239a
---

Ein Ostrel-Controller ist ein Symfony-Controller. Seine Routen werden mit einem Attribut pro HTTP-Methode aus dem Namespace `Ostrel\Attribute` deklariert: `#[Get]`, `#[GetList]`, `#[Post]`, `#[Put]`, `#[Patch]` und `#[Delete]`.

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

| Anfrage | Antwort |
|---|---|
| `GET /books/1` | `200`, das Buch |
| `POST /books` | `201`, das neue Buch |
| `DELETE /books/1` | `204`, kein Inhalt |

## Die Attribute

Jedes Attribut erweitert das Symfony-Attribut [`#[Route]`][symfony-routing] und legt dessen HTTP-Methode fest. Es akzeptiert dieselben Argumente, ohne `methods`: `name`, `requirements`, `defaults`, `condition`, `priority` und die übrigen funktionieren wie in Symfony.

Ostrel fügt zwei Argumente hinzu:

| Argument | Bedeutung |
|---|---|
| `status` | Statuscode der Antwort, siehe [Antworten und Formate](responses.md) |
| `handler` | Aufrufbare Klasse, die eine auf einem DTO deklarierte Route verarbeitet, siehe [Routen auf DTOs](dto-routes.md) |

`#[GetList]` deklariert eine Route, die eine Collection zurückgibt, mit eigenen Argumenten für Paginierung und Sortierung: siehe [Collections](collections.md).

Das Symfony-Attribut `#[Route]` funktioniert weiterhin, und beide lassen sich mischen. Im obigen Beispiel stellt `#[Route('/books')]` auf der Klasse jedem Pfad ein Präfix voran. Eine nur mit `#[Route]` deklarierte Route behält das Verhalten von Symfony: Ihr Controller gibt eine `Response` zurück oder verwendet das Symfony-Attribut `#[Serialize]`.

## Argumente des Controllers

Die Argumente werden von Symfony aufgelöst, wie in jedem Controller:

- Pfadparameter (`int $id`), mit dem Typ des Arguments;
- die Payload der Anfrage, auf ein DTO[^dto] abgebildet und von [`#[MapRequestPayload]`][symfony-mapping] validiert;
- der Query-String, befüllt von `#[MapQueryString]` oder bei einer Liste von `#[MapFilter]`;
- aus dem Pfad geladene Doctrine-Entitäten (`Book $book`), siehe [Entitäten in Routen](../doctrine/entities.md).

Ostrel ergänzt die Argumente `Pagination` und `Sort` von Collection-Routen.

## Was der Controller zurückgibt

Der Controller gibt ein Objekt, ein Array oder `null` zurück. Ostrel serialisiert es im vom Client angeforderten Format: Es muss keine `Response` erzeugt werden. Eine vom Controller zurückgegebene `Response` wird unverändert gesendet.

Entitäten werden nie serialisiert: Gib ein Ausgabe-DTO zurück, wie `BookView` oben. [Antworten und Formate](responses.md) beschreibt die Regeln im Detail.

## Fehler

Eine vom Controller geworfene Exception wird zu einem Problem nach [RFC 9457][rfc9457]. Im Beispiel deklariert `BookNotFound` seinen Status und seinen Problemtyp mit `#[Problem]`:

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

Siehe [Fehler](errors.md).

Das Design der Attribute ist in [ADR 0005](../../adr/0005-routing-attributes.md) beschrieben.

[^dto]: Data Transfer Object: ein einfaches Objekt, das Daten zwischen HTTP und der Anwendung transportiert.

[symfony-routing]: https://symfony.com/doc/current/routing.html
[symfony-mapping]: https://symfony.com/doc/current/controller.html#automatic-mapping-of-the-request
[rfc9457]: https://www.rfc-editor.org/rfc/rfc9457
