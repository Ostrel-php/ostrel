---
title: Rutas en los DTO
description: Declara una ruta en el DTO que acepta, gestionada por una clase invocable.
source_blob: 43a19ecafb30
---

Una ruta se puede declarar en el DTO[^dto] de entrada que acepta, en lugar de en un controlador. El DTO muestra entonces todo su contrato HTTP en un solo lugar: ruta, método y payload.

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

El argumento `handler` indica la clase que gestiona la ruta. Es un servicio invocable, escrito como un controlador:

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

El handler es el controlador de la ruta: `debug:router` lo muestra, y se puede depurar como cualquier controlador. Ostrel nunca proporciona un controlador genérico.

## Cargar las rutas

Las rutas declaradas en los DTO las carga el recurso `ostrel.dto_routes`. La recipe de Flex lo importa en `config/routes/ostrel.yaml`:

```yaml
ostrel_dto_routes:
    resource: ostrel.dto_routes
```

Los DTO se encuentran por autoconfiguración: deben estar en un directorio cargado como servicios, como ocurre con `src/` en una aplicación Symfony. Quedan excluidos del contenedor: un DTO nunca es un servicio.

## Reglas

- El handler mapea el DTO él mismo, con `#[MapRequestPayload]` para un payload o `#[MapQueryString]` para una query string. Nada se mapea de forma implícita.
- Los parámetros de la ruta son argumentos del handler (`int $id`), nunca propiedades del DTO: el DTO solo describe el payload.
- Los atributos son repetibles: un DTO usado por varias rutas declara cada una de ellas, con su propio handler.
- Una ruta sin `name` recibe el nombre que Symfony da a un controlador invocable, derivado de la clase del handler.
- `handler` solo se permite en una clase. En un método de controlador, es un error.
- Los controladores y los DTO pueden declarar rutas en la misma aplicación.

La compilación del contenedor falla, con un mensaje que indica la clase, cuando un handler no es un servicio, no tiene un método `__invoke()` público, no tiene ningún argumento tipado con el DTO o declara rutas él mismo.

## Cuándo usarlo

Las rutas en controladores agrupan las operaciones de un recurso; las rutas en DTO mantienen una operación por clase. Ambas obtienen las mismas funcionalidades: [respuestas](responses.md), [errores](errors.md), [colecciones](collections.md) con `#[GetList]` en un DTO de filtro, y [OpenAPI](openapi.md).

`ostrel:make:dto` genera el DTO, y `ostrel:make:handler` el handler, declarando su ruta en el DTO.

El diseño se describe en el [ADR 0008](../../adr/0008-dto-routes.md).

[^dto]: Data Transfer Object: un objeto simple que transporta datos entre HTTP y la aplicación.
