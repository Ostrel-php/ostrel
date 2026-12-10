---
title: Entidades en las rutas
description: Carga la entidad de una ruta desde su path y mantenla fuera de las respuestas.
source_blob: 056d50aa163c
---

Ostrel funciona con cualquier fuente de datos. Con Doctrine ORM 3.7 o superior y DoctrineBundle 3, añade un bridge: utilidades para las [listas](lists.md) y algunas correcciones en la forma en que Symfony carga las entidades. El bridge se activa en cuanto DoctrineBundle está registrado, sin nada que configurar.

```bash
composer require symfony/orm-pack
```

## Cargar la entidad de una ruta

Symfony carga desde el path la entidad tipada en un argumento. `{id:book}` lee el argumento `book` por su campo `id`:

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

- La firma indica lo que se carga: `Book $book` es una consulta, ejecutada antes del método. Otro campo de la entidad funciona igual: `{slug:book}`.
- Un identificador desconocido produce un problema `404`, antes de validar el payload.
- Nada se guarda de forma implícita: el método llama a `flush()`.
- Lo mismo funciona en los handlers de las [rutas en los DTO](../guides/dto-routes.md).

Para los demás casos, como varios campos o un método de repositorio con joins, usa el atributo [`#[MapEntity]`][map-entity] de Symfony. Para ejecutar la consulta tú mismo, tipa el argumento como `int $id`.

### Lo que añade el bridge

- **Ningún `500` ante un valor mal formado.** PostgreSQL se niega a comparar algunos valores con una columna, como un número demasiado grande para una columna entera o un UUID mal formado: Symfony responde entonces `500`. En las rutas de Ostrel, estos valores producen un problema `404`, como un identificador desconocido. Solo se traducen los errores de base de datos causados por el valor.
- **OpenAPI.** Las variables del path reciben el tipo de la propiedad correspondiente de la entidad, y la operación describe su respuesta `404`. Consulta [OpenAPI](../guides/openapi.md).

## Las entidades se quedan fuera de las respuestas

Serializar una entidad en una ruta de Ostrel siempre falla, en todos los entornos:

```json
{
    "type": "about:blank",
    "title": "Internal Server Error",
    "status": 500,
    "detail": "The Doctrine entity \"App\\Entity\\Book\" cannot be serialized by an Ostrel route. Return an output DTO, or declare one with #[Serialize(map: ...)].",
    "instance": "urn:uuid:ea2f6d00-033f-42d7-bea4-408d18959eae"
}
```

El `detail` anterior se muestra en modo debug; en producción, los clientes solo ven `Internal Server Error`. Devuelve en su lugar un DTO de salida, construido con ObjectMapper como arriba o con la opción `map` de `#[Serialize]`: consulta [Respuestas y formatos](../guides/responses.md#dto-de-salida).

Con DoctrineBundle, la protección lee los metadatos de Doctrine: cubre las entidades mapeadas con atributos, XML o PHP, y los proxies de las entidades lazy.

## Generar el código

`ostrel:make:crud` escribe un controlador, los DTO y el filtro de una entidad, usando los mecanismos de esta página y las [listas](lists.md) del bridge. Consulta [Comandos maker](../tools/maker.md).

El diseño se describe en el [ADR 0019](../../adr/0019-doctrine-bridge.md).

[map-entity]: https://symfony.com/doc/current/doctrine.html
