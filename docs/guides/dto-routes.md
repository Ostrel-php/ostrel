---
title: Routes on DTOs
description: Declare a route on the DTO it accepts, handled by an invokable class.
---

A route can be declared on the input DTO[^dto] it accepts, instead of a controller. The DTO then shows its whole HTTP contract in one place: path, method and payload.

```php
namespace App\Dto\Book;

use App\Handler\RenameBookHandler;
use Ostrel\Attribute\Put;
use Symfony\Component\Validator\Constraints as Assert;

#[Put('/books/{id}/title', name: 'book_rename', handler: RenameBookHandler::class)]
final readonly class RenameBook
{
    public function __construct(
        #[Assert\NotBlank]
        public string $title,
    ) {
    }
}
```

The `handler` argument names the class handling the route. It is an invokable service, written like a controller:

```php
namespace App\Handler;

use App\Dto\Book\BookView;
use App\Dto\Book\RenameBook;
use App\Exception\BookNotFound;
use App\Repository\BookRepository;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;

final readonly class RenameBookHandler
{
    public function __construct(private BookRepository $books)
    {
    }

    public function __invoke(int $id, #[MapRequestPayload] RenameBook $input): BookView
    {
        $book = $this->books->find($id) ?? throw new BookNotFound($id);
        $book->rename($input->title);

        return BookView::from($book);
    }
}
```

The handler is the controller of the route: `debug:router` shows it, and it can be debugged like any controller. Ostrel never provides a generic controller.

## Loading the routes

The routes declared on DTOs are loaded by the `ostrel.dto_routes` resource. The Flex recipe imports it in `config/routes/ostrel.yaml`:

```yaml
ostrel_dto_routes:
    resource: ostrel.dto_routes
```

The DTOs are found by autoconfiguration: they must be in a directory loaded as services, which is the case of `src/` in a Symfony application. They are excluded from the container: a DTO is never a service.

## Rules

- The handler maps the DTO itself, with `#[MapRequestPayload]` for a payload or `#[MapQueryString]` for a query string. Nothing is mapped implicitly.
- Path parameters are arguments of the handler (`int $id`), never properties of the DTO: the DTO describes the payload only.
- The attributes are repeatable: a DTO used by several routes declares each of them, with its own handler.
- A route without a `name` gets the name Symfony gives to an invokable controller, derived from the handler class.
- `handler` is only allowed on a class. On a controller method, it is an error.
- Controllers and DTOs can declare routes in the same application.

The container compilation fails, with a message naming the class, when a handler is not a service, has no public `__invoke()` method, has no argument typed with the DTO, or declares routes itself.

## When to use it

Routes on controllers group the operations of a resource; routes on DTOs keep one operation per class. Both get the same features: [responses](responses.md), [errors](errors.md), [collections](collections.md) with `#[GetList]` on a filter DTO, and [OpenAPI](openapi.md).

`ostrel:make:dto` generates the DTO, and `ostrel:make:handler` the handler, declaring its route on the DTO.

The design is described in [ADR 0008](../adr/0008-dto-routes.md).

[^dto]: Data Transfer Object: a plain object carrying data between HTTP and the application.
