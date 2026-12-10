---
title: Routes and controllers
description: Declare the routes of an API with one attribute per HTTP method.
---

An Ostrel controller is a Symfony controller. Its routes are declared with one attribute per HTTP method, from the `Ostrel\Attribute` namespace: `#[Get]`, `#[GetList]`, `#[Post]`, `#[Put]`, `#[Patch]` and `#[Delete]`.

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

| Request | Response |
|---|---|
| `GET /books/1` | `200`, the book |
| `POST /books` | `201`, the new book |
| `DELETE /books/1` | `204`, no content |

## The attributes

Each attribute extends the Symfony [`#[Route]`][symfony-routing] attribute and fixes its HTTP method. It takes the same arguments, without `methods`: `name`, `requirements`, `defaults`, `condition`, `priority` and the others work as in Symfony.

Ostrel adds two arguments:

| Argument | Meaning |
|---|---|
| `status` | Status code of the response, see [Responses and formats](responses.md) |
| `handler` | Invokable class handling a route declared on a DTO, see [Routes on DTOs](dto-routes.md) |

`#[GetList]` declares a route returning a collection, with its own arguments for pagination and sorting: see [Collections](collections.md).

The Symfony `#[Route]` attribute keeps working, and both can be mixed. In the example above, `#[Route('/books')]` on the class prefixes every path. A route declared with `#[Route]` alone keeps the Symfony behavior: its controller returns a `Response`, or uses the Symfony `#[Serialize]` attribute.

## Arguments of the controller

The arguments are resolved by Symfony, as in any controller:

- path parameters (`int $id`), with the type of the argument;
- the request payload, mapped to a DTO[^dto] and validated by [`#[MapRequestPayload]`][symfony-mapping];
- the query string, mapped by `#[MapQueryString]`, or by `#[MapFilter]` on a list;
- Doctrine entities loaded from the path (`Book $book`), see [Entities in routes](../doctrine/entities.md).

Ostrel adds the `Pagination` and `Sort` arguments of collection routes.

## What the controller returns

The controller returns an object, an array, or `null`. Ostrel serializes it in the format asked by the client: no `Response` to build. A `Response` returned by the controller is sent unchanged.

Entities are never serialized: return an output DTO, such as `BookView` above. [Responses and formats](responses.md) details the rules.

## Errors

An exception thrown by the controller becomes an [RFC 9457][rfc9457] problem. In the example, `BookNotFound` declares its status and its problem type with `#[Problem]`:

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

See [Errors](errors.md).

The design of the attributes is described in [ADR 0005](../adr/0005-routing-attributes.md).

[^dto]: Data Transfer Object: a plain object carrying data between HTTP and the application.

[symfony-routing]: https://symfony.com/doc/current/routing.html
[symfony-mapping]: https://symfony.com/doc/current/controller.html#automatic-mapping-of-the-request
[rfc9457]: https://www.rfc-editor.org/rfc/rfc9457
