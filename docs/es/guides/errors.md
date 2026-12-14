---
title: Errores
description: Todos los errores se responden como un problema RFC 9457, y cómo declarar los tuyos.
source_blob: 6ebb99e58b85
---

Todos los errores de una API Ostrel se responden como un problema, el formato de la [RFC 9457][rfc9457] (Problem Details for HTTP APIs). Esto incluye los errores de validación y las peticiones que no coinciden con ninguna ruta.

```json
{
    "type": "https://symfony.com/errors/validation",
    "title": "Validation Failed",
    "status": 422,
    "detail": "title: This value should not be blank.",
    "instance": "urn:uuid:65c5ddec-e328-41e3-a9c2-61827ccfe66f",
    "violations": [
        {
            "propertyPath": "title",
            "title": "This value should not be blank.",
            "template": "This value should not be blank.",
            "parameters": {"{{ value }}": "\"\""},
            "type": "urn:uuid:c1051bb4-d103-4f74-8988-acbcafc7fdc3"
        }
    ]
}
```

## Miembros

| Miembro | Valor |
|---|---|
| `type` | El tipo de problema de la excepción, `about:blank` cuando no tiene ninguno |
| `title` | El título del tipo de problema o, en su defecto, la frase de motivo del estado, como `Not Found` |
| `status` | El código de estado de la respuesta |
| `detail` | El mensaje de la excepción, cuando está destinado a los clientes (ver más abajo) |
| `instance` | Un identificador de correlación, ver más abajo |

En modo debug, Symfony añade la clase de la excepción y su traza.

## Formatos

Los problemas siguen el formato de la respuesta, negociado a partir de la cabecera `Accept` (consulta [Respuestas y formatos](responses.md)):

| Formato | Tipo de medio |
|---|---|
| JSON | `application/problem+json` |
| XML | `application/problem+xml`, con una raíz `<problem xmlns="urn:ietf:rfc:7807">` |

Cuando el cliente no acepta ningún formato activado, el problema se envía en JSON.

## Declarar un tipo de problema

Una excepción de tu aplicación declara su tipo de problema con `#[Problem]`:

```php
namespace App\Exception;

use Ostrel\Attribute\Problem;

#[Problem(type: 'https://api.example.com/problems/book-not-found', title: 'Book not found', status: 404)]
final class BookNotFound extends \RuntimeException
{
    public function __construct(public readonly int $bookId)
    {
        parent::__construct(\sprintf('No book has the identifier %d.', $bookId));
    }
}
```

Lanzada por un controlador, produce:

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

| Argumento | Significado | Por defecto |
|---|---|---|
| `type` | URI que identifica el tipo de problema | `about:blank` |
| `title` | Resumen breve del tipo de problema | La frase de motivo del estado |
| `status` | Código de estado de la respuesta | El estado de la excepción, `500` cuando no es una excepción HTTP |

- El mensaje de la excepción se convierte en `detail`.
- Sus propiedades públicas se convierten en miembros de extensión, como `bookId`.
- Las subclases heredan el atributo.
- Un estado definido para la excepción bajo `framework.exceptions` tiene prioridad sobre `status`.

## Mensajes que se mantienen privados

Un mensaje de excepción puede contener información interna, como un nombre de clase o una consulta. Por eso el mensaje solo se envía como `detail` cuando está destinado a los clientes:

- las excepciones que llevan `#[Problem]`, incluidas las que lanza Ostrel;
- los errores de validación.

Las demás excepciones reciben la frase de motivo de su estado, como `Internal Server Error`, salvo que el modo debug esté activado.

## Identificador de correlación

Cuando la excepción no define `instance`, Ostrel lo rellena con un nuevo identificador, `urn:uuid:` seguido de un UUID. Un cliente puede enviarlo a tu soporte, que encuentra el error en los logs: con Monolog, el registro de log de la excepción lo contiene como `problem_instance` en sus datos `extra`.

Una excepción define su propio `instance` con una propiedad pública `instance`. Para no enviar ningún identificador:

```yaml
# config/packages/ostrel.yaml
ostrel:
    errors:
        instance: none
```

## Errores de validación

El Validator de Symfony comprueba las restricciones declaradas en los DTO mapeados por `#[MapRequestPayload]`, `#[MapQueryString]` y `#[MapFilter]`. Un fallo produce un problema con el miembro `violations` de Symfony, mostrado al principio de esta página.

| Error | Estado |
|---|---|
| Payload que no se puede decodificar | `400` |
| Payload en un formato no soportado | `415` |
| Payload que no supera la validación | `422` |
| Filtro, orden o paginación que no supera la validación | `400` |

## Limitar los problemas a la API

Por defecto, todas las peticiones reciben respuestas de problema. Una aplicación que también sirve páginas HTML puede limitarlas a algunas rutas, con expresiones regulares:

```yaml
# config/packages/ostrel.yaml
ostrel:
    errors:
        paths: ['^/api/']
```

Las expresiones no están ancladas: `/api` también coincide con `/docs/api-guide`. Empiézalas con `^`.

Se usa la ruta de la URL en lugar de la ruta de Symfony, ya que una petición que no coincide con ninguna ruta no tiene ruta. Las demás peticiones conservan las páginas de error de Symfony.

`ostrel.errors.enabled: false` desactiva por completo los problemas. Consulta [Configuración](../configuration.md).

El diseño se describe en el [ADR 0010](../../adr/0010-error-handling.md).

[rfc9457]: https://www.rfc-editor.org/rfc/rfc9457
