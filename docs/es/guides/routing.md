---
title: Rutas y controladores
description: Declara las rutas de una API con un atributo por método HTTP.
source_blob: 1cef675e239a
---

Un controlador de Ostrel es un controlador de Symfony. Sus rutas se declaran con un atributo por método HTTP, del namespace `Ostrel\Attribute`: `#[Get]`, `#[GetList]`, `#[Post]`, `#[Put]`, `#[Patch]` y `#[Delete]`.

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

| Petición | Respuesta |
|---|---|
| `GET /books/1` | `200`, el libro |
| `POST /books` | `201`, el nuevo libro |
| `DELETE /books/1` | `204`, sin contenido |

## Los atributos

Cada atributo extiende el atributo [`#[Route]`][symfony-routing] de Symfony y fija su método HTTP. Acepta los mismos argumentos, salvo `methods`: `name`, `requirements`, `defaults`, `condition`, `priority` y los demás funcionan como en Symfony.

Ostrel añade dos argumentos:

| Argumento | Significado |
|---|---|
| `status` | Código de estado de la respuesta, consulta [Respuestas y formatos](responses.md) |
| `handler` | Clase invocable que gestiona una ruta declarada en un DTO, consulta [Rutas en los DTO](dto-routes.md) |

`#[GetList]` declara una ruta que devuelve una colección, con sus propios argumentos para la paginación y la ordenación: consulta [Colecciones](collections.md).

El atributo `#[Route]` de Symfony sigue funcionando, y ambos se pueden combinar. En el ejemplo anterior, `#[Route('/books')]` en la clase añade un prefijo a todas las rutas. Una ruta declarada solo con `#[Route]` conserva el comportamiento de Symfony: su controlador devuelve una `Response`, o usa el atributo `#[Serialize]` de Symfony.

## Argumentos del controlador

Symfony resuelve los argumentos, como en cualquier controlador:

- los parámetros de la ruta (`int $id`), con el tipo del argumento;
- el payload de la petición, mapeado a un DTO[^dto] y validado por [`#[MapRequestPayload]`][symfony-mapping];
- la query string, mapeada por `#[MapQueryString]`, o por `#[MapFilter]` en una lista;
- las entidades Doctrine cargadas desde el path (`Book $book`), consulta [Entidades en las rutas](../doctrine/entities.md).

Ostrel añade los argumentos `Pagination` y `Sort` de las rutas de colección.

## Qué devuelve el controlador

El controlador devuelve un objeto, un array o `null`. Ostrel lo serializa en el formato pedido por el cliente: no hay que construir ninguna `Response`. Una `Response` devuelta por el controlador se envía sin cambios.

Las entidades nunca se serializan: devuelve un DTO de salida, como `BookView` arriba. [Respuestas y formatos](responses.md) detalla las reglas.

## Errores

Una excepción lanzada por el controlador se convierte en un problema [RFC 9457][rfc9457]. En el ejemplo, `BookNotFound` declara su estado y su tipo de problema con `#[Problem]`:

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

Consulta [Errores](errors.md).

El diseño de los atributos se describe en el [ADR 0005](../../adr/0005-routing-attributes.md).

[^dto]: Data Transfer Object: un objeto simple que transporta datos entre HTTP y la aplicación.

[symfony-routing]: https://symfony.com/doc/current/routing.html
[symfony-mapping]: https://symfony.com/doc/current/controller.html#automatic-mapping-of-the-request
[rfc9457]: https://www.rfc-editor.org/rfc/rfc9457
