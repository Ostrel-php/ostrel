---
title: OpenAPI
description: El documento OpenAPI 3.1 de tu API, generado a partir del código.
source_blob: 1ff7a87df3b3
---

Ostrel genera el documento [OpenAPI 3.1][openapi] de tu API a partir de lo que el código ya declara: rutas, payloads, DTO de salida, restricciones de validación, colecciones y problemas. No hace falta ningún atributo de OpenAPI.

## Obtener el documento

El documento se construye durante el calentamiento de la caché, nunca durante una petición. En modo debug, se reconstruye cuando cambia una ruta o una clase descrita.

Escríbelo en la salida estándar o en un archivo, para la CI, las exportaciones y la generación de clientes:

```bash
php bin/console ostrel:openapi:dump
php bin/console ostrel:openapi:dump --output=openapi.json
php bin/console ostrel:openapi:dump --format=yaml   # Needs symfony/yaml
```

Sírvelo por HTTP definiendo su ruta:

```yaml
# config/packages/ostrel.yaml
ostrel:
    openapi:
        path: /openapi.json
        info:
            title: Library API
            version: 1.2.0
            description: Books and authors.
```

La ruta no está definida por defecto, para que la superficie de la API no se publique por accidente. El documento se sirve en JSON, mediante una ruta del recurso `ostrel.dto_routes` que importa toda aplicación Ostrel. Symfony Security se aplica a esta ruta como a cualquier otra: protégela con `access_control`.

```yaml
# config/packages/security.yaml
security:
    access_control:
        - { path: ^/openapi\.json$, roles: ROLE_ADMIN }
```

No se incluye ninguna interfaz de documentación: cualquier visor de OpenAPI puede leer el documento.

Con [versiones de la API](versioning.md), cada versión tiene su propio documento, servido bajo el prefijo de la versión (`/v2/openapi.json`) y escrito con `--api-version=2`.

## Qué se describe

Solo se describen las rutas declaradas con un atributo de Ostrel: un `#[Route]` de Symfony no dice lo suficiente sobre sus respuestas. Un procesador puede añadir otras (ver más abajo).

| Origen | Descripción |
|---|---|
| Ruta | Ruta, método y parámetros de ruta; los `requirements` de los parámetros de tipo string se convierten en un `pattern` |
| `#[MapRequestPayload]`, o el DTO que declara la ruta | Cuerpo de la petición |
| `#[MapUploadedFile]` | Un cuerpo de petición `multipart/form-data`, con una propiedad binaria por archivo; los `mimeTypes` de una restricción `File` dan su tipo de contenido |
| Tipo de retorno, o el destino de `#[Serialize(map: ...)]` | Cuerpo de la respuesta, con el estado de la ruta |
| `#[GetList]` | El envoltorio de la colección, los parámetros de paginación (número de página o cursor) con sus límites, el parámetro `sort` con los valores aceptados |
| `#[MapFilter]`, `#[MapQueryString]` | Un parámetro de consulta por propiedad, `price[gte]` para las propiedades anidadas |
| Restricciones de validación | Palabras clave de JSON Schema: `minLength`, `maximum`, `enum`, `format`... |
| Problemas | Los errores con los que puede responder cada operación, ver más abajo |

Todos los formatos activados, `application/json` y `application/xml`, comparten los mismos esquemas.

También se leen los tipos genéricos escritos en PHPDoc: `@return Page<BookView>` describe los elementos de una página, `@var list<string>` un array de strings.

### Restricciones de validación

Las restricciones de Symfony de un DTO se convierten en palabras clave de JSON Schema. Por ejemplo:

```php
final readonly class CreateBook
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 200)]
        public string $title,
        #[Assert\Range(min: 1450, max: 2100)]
        public ?int $year = null,
    ) {
    }
}
```

`title` es obligatorio, con `minLength: 1` y `maxLength: 200`; `year` recibe `minimum: 1450` y `maximum: 2100`. Las restricciones sin equivalente en JSON Schema, como `Callback`, `Expression` o las tuyas propias, se omiten: el documento puede ser menos estricto que la validación, nunca más. El [ADR 0014](../../adr/0014-openapi.md) lista todas las restricciones traducidas.

### Problemas

El esquema `Problem` es compartido, en `application/problem+json` y `application/problem+xml`. Cada operación lista los problemas que puede producir:

- `400` para un filtro, un orden o una página no válidos;
- `400`, `415` y `422` para un cuerpo de petición mal formado, en un formato no soportado o no válido;
- `406` cuando el formato se negocia;
- las excepciones declaradas con `#[ApiDoc(problems: [...])]`, ver más abajo.

Una excepción con un tipo [`#[Problem]`](errors.md) recibe su propio esquema, que extiende `Problem` con su `type`, su `title` y sus propiedades públicas.

## Descripciones

El resumen y la descripción de una operación vienen del PHPDoc del método del controlador, o del DTO que declara la ruta: el primer párrafo es el resumen y los siguientes, la descripción. Los parámetros de ruta se describen con las etiquetas `@param` del método, las propiedades con su propio PHPDoc, y `@deprecated` marca la operación como obsoleta.

```php
/**
 * Read a book.
 *
 * The book is returned with its author.
 *
 * @param int $id Identifier of the book
 */
#[Get('/books/{id}')]
public function show(int $id): BookView
```

Las operaciones se agrupan por etiqueta: el nombre corto del controlador, o del DTO, sin el sufijo `Controller` (`Book` para `BookController`).

## `#[ApiDoc]`

`#[ApiDoc]` completa lo que el código no puede expresar. Se coloca en un método de controlador, en una clase de controlador, para todas sus operaciones, o en un DTO que declara rutas; el método tiene prioridad sobre la clase.

```php
use Ostrel\Attribute\ApiDoc;

#[ApiDoc(summary: 'Read a book', tags: ['Catalog'], problems: [BookNotFound::class])]
#[Get('/books/{id}')]
public function show(int $id): BookView
```

| Argumento | Significado | Por defecto |
|---|---|---|
| `summary` | Resumen breve | El primer párrafo del PHPDoc |
| `description` | Descripción más larga | Los párrafos siguientes del PHPDoc |
| `tags` | Etiquetas que agrupan la operación | El nombre corto del controlador o del DTO |
| `deprecated` | Si la operación está obsoleta | La etiqueta `@deprecated` del PHPDoc |
| `problems` | Excepciones con las que puede responder la operación | Ninguna |
| `hidden` | Si la operación se omite del documento, como una ruta interna o de administración | `false` |

El estado de una excepción declarada viene de `framework.exceptions`, después de su `#[Problem]`, y después de la propia excepción cuando es una excepción HTTP construida sin argumentos, como `NotFoundHttpException`; `500` cuando no es una excepción HTTP. Las excepciones de Symfony construidas con argumentos, `UnauthorizedHttpException` y `MethodNotAllowedHttpException`, también se conocen. Otra excepción HTTP que recibe su estado en su constructor detiene la construcción del documento: declara su estado con `#[Problem(status: ...)]`.

El documento describe una operación por ruta y método. Dos rutas que comparten ambos, y que solo se diferencian por su host o su condición, detienen la construcción del documento: omite una con `#[ApiDoc(hidden: true)]`.

## Procesadores

Para lo que Ostrel no puede saber, como los esquemas de seguridad, los servidores o los ejemplos, un servicio que implementa `OpenApiProcessorInterface` recibe el documento y lo devuelve modificado:

```php
namespace App\OpenApi;

use Ostrel\OpenApi\OpenApiProcessorInterface;

final class SecurityProcessor implements OpenApiProcessorInterface
{
    public function process(array $document): array
    {
        $document['components']['securitySchemes']['bearer'] = ['type' => 'http', 'scheme' => 'bearer'];
        $document['security'] = [['bearer' => []]];

        return $document;
    }
}
```

Los procesadores se autoconfiguran y se ejecutan por orden decreciente de prioridad de su etiqueta `ostrel.openapi.processor`. Se ejecutan cuando se construye el documento, no en cada petición. En el array que reciben, los objetos JSON vacíos son instancias de `\stdClass`.

## Comprobar el documento en la CI

Volcar el documento en la CI y compararlo con la versión anterior muestra todos los cambios del contrato de la API, incluidos los que romperían a los clientes:

```bash
php bin/console ostrel:openapi:dump --output=openapi.json
git diff --exit-code openapi.json
```

`ostrel.openapi.enabled: false` desactiva la generación. Consulta [Configuración](../configuration.md).

El diseño se describe en el [ADR 0014](../../adr/0014-openapi.md).

[openapi]: https://spec.openapis.org/oas/v3.1.2.html
