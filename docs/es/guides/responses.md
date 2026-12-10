---
title: Respuestas y formatos
description: Cómo convierte Ostrel en una respuesta el valor devuelto por un controlador.
source_blob: e4bc62156ea6
---

En una ruta de Ostrel, el controlador devuelve un valor y Ostrel lo serializa en el formato pedido por el cliente. Esta página describe las reglas. Se aplican a las rutas declaradas con un atributo de Ostrel, en un controlador o en un DTO; una ruta declarada solo con el atributo `#[Route]` de Symfony no se modifica.

## Código de estado

El código de estado se elige en este orden:

1. el argumento `status` del atributo de ruta, como `#[Post('/books', status: 201)]`;
2. el `code` de un atributo `#[Serialize]` de Symfony en el controlador, `200` si no se indica;
3. `204 No Content` cuando el controlador devuelve `null` o es `void`;
4. `200 OK`.

Un resultado `null` siempre produce un cuerpo vacío. Una `Response` devuelta por el controlador se envía sin cambios, con su propio estado.

## Formatos

El formato se negocia a partir de la cabecera `Accept`, entre los formatos activados bajo `ostrel.view.formats`:

| Formato | Tipo de medio |
|---|---|
| `json` | `application/json` |
| `xml` | `application/xml` |

```bash
curl -H 'Accept: application/xml' https://api.example.com/books/1
```

```xml
<?xml version="1.0"?>
<response><id>1</id><title>Dune</title><author>Frank Herbert</author></response>
```

- Sin cabecera `Accept`, la respuesta es en JSON.
- Cuando el cliente acepta varios formatos con la misma calidad, decide el orden de `ostrel.view.formats`.
- La respuesta lleva el tipo de medio pedido por el cliente, como `text/xml`, o el estándar cuando el cliente envió un comodín.
- Cuando ningún formato activado es aceptable, la respuesta es un problema `406 Not Acceptable`. Se envía antes de que se ejecute el controlador, así que no se modifica nada.
- Un formato fijado por la ruta, con el argumento `format`, tiene prioridad.
- Las respuestas negociadas llevan una cabecera `Vary: Accept`.

Para servir solo JSON:

```yaml
# config/packages/ostrel.yaml
ostrel:
    view:
        formats: [json]
```

El JSON se escribe sin escapar las barras ni los caracteres Unicode: `/books` y `é` se quedan tal cual, en lugar de `\/books` y `\u00e9`.

`#[MapRequestPayload]` decodifica los payloads de las peticiones según su `Content-Type`, en JSON o XML.

## DTO de salida

Una entidad nunca se serializa directamente: la respuesta contiene lo que declara un DTO[^dto] de salida, y nada más. Hay dos formas de construirlo.

Construirlo en el controlador:

```php
#[Get('/books/{id}')]
public function show(Book $book): BookView
{
    return BookView::from($book);
}
```

O devolver la entidad y declarar el DTO con la opción `map` de `#[Serialize]`. El [ObjectMapper][object-mapper] de Symfony copia entonces las propiedades con el mismo nombre:

```php
use Symfony\Component\HttpKernel\Attribute\Serialize;

#[Get('/books/{id}')]
#[Serialize(map: BookView::class)]
public function show(Book $book): Book
{
    return $book;
}
```

En una [colección](collections.md), `map` se aplica a cada elemento.

### La protección de entidades

Serializar una entidad Doctrine en una ruta de Ostrel siempre falla, en todos los entornos:

```
The Doctrine entity "App\Entity\Book" cannot be serialized by an Ostrel route. Return an output DTO, or declare one with #[Serialize(map: ...)].
```

La protección también detecta una entidad anidada en un DTO. Solo se aplica a las respuestas de las rutas de Ostrel: los demás usos del Serializer en tu aplicación no se ven afectados. Las respuestas en streaming (`stream: true`) no se comprueban.

## Opciones de `#[Serialize]`

El atributo `#[Serialize]` de Symfony sigue disponible en el controlador de una ruta de Ostrel, para lo que Ostrel no define:

```php
#[Get('/books/{id}')]
#[Serialize(headers: ['Cache-Control' => 'max-age=60'], context: ['groups' => ['public']])]
public function show(Book $book): BookView
```

Ostrel lo lee y conserva sus opciones `headers`, `context`, `map` y `stream`. Un `json_encode_options` indicado en el `context` reemplaza las opciones JSON de Ostrel.

## Sin la capa de vista

`ostrel.view.enabled: false` desactiva estas reglas: los controladores devuelven entonces su propia `Response`. El argumento `status` y `#[GetList]` necesitan la capa de vista, así que usarlos es un error al compilar el contenedor. Consulta [Configuración](../configuration.md).

El diseño se describe en el [ADR 0009](../../adr/0009-view-layer.md).

[^dto]: Data Transfer Object: un objeto simple que transporta datos entre HTTP y la aplicación.

[object-mapper]: https://symfony.com/doc/current/object_mapper.html
