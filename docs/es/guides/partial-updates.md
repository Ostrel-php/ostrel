---
title: Actualizaciones parciales
description: Escribe rutas PATCH que distinguen un campo ausente de un campo puesto a null.
source_blob: fa4ec49150e9
---

Una petición `PATCH` solo contiene los campos que hay que modificar. La aplicación debe distinguir un campo ausente, que conserva su valor, de un campo puesto a `null`, que lo borra. Ostrel no añade ningún tipo para esto: basta una clase PHP simple, con el Serializer, el Validator y el ObjectMapper de Symfony.

## El payload

El payload de una ruta `#[Patch]` es una clase mutable cuyas propiedades tienen un tipo y **ningún valor por defecto**:

```php
namespace App\Dto\Book;

use Symfony\Component\Validator\Constraints as Assert;

final class UpdateBook
{
    #[Assert\NotBlank(allowNull: true)]
    public string $title;

    #[Assert\Length(max: 200)]
    public ?string $subtitle;
}
```

Una propiedad ausente del payload se queda sin inicializar. ObjectMapper omite las propiedades no inicializadas, así que la entidad solo recibe los campos enviados por el cliente:

```php
use Ostrel\Attribute\Patch;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\ObjectMapper\ObjectMapperInterface;

#[Patch('/books/{id:book}')]
public function update(Book $book, #[MapRequestPayload] UpdateBook $input): BookView
{
    $this->objectMapper->map($input, $book);
    $this->entityManager->flush();

    return BookView::from($book);
}
```

| Payload | `title` | `subtitle` |
|---|---|---|
| `{}` | sin cambios | sin cambios |
| `{"subtitle": "Part one"}` | sin cambios | modificado |
| `{"subtitle": null}` | sin cambios | borrado |
| `{"title": null}` | `422` | sin cambios |
| `{"title": ""}` | `422` | sin cambios |

El tipo de la propiedad decide si se acepta `null`: `string` lo rechaza, `?string` borra el valor.

## `NotBlank(allowNull: true)`

El Validator lee una propiedad ausente como `null`. Un `NotBlank` simple rechaza `null`, así que haría el campo obligatorio en todas las peticiones. `allowNull: true` deja pasar el campo ausente, y sigue rechazando la cadena vacía:

| Declaración | Ausente | `null` | `""` |
|---|---|---|---|
| `#[NotBlank] public string $title;` | `422`, por eso se rechaza al compilar el contenedor | `422` | `422` |
| `#[NotBlank(allowNull: true)] public string $title;` | sin cambios | `422` | `422` |
| `#[NotBlank(allowNull: true)] public ?string $title;` | sin cambios | borrado | `422` |

`NotNull` no es necesario: un tipo no nullable ya rechaza `null`.

## Comprobado en la compilación

Estos errores pasarían desapercibidos, así que Ostrel comprueba el payload de cada ruta `#[Patch]` al compilar el contenedor. Rechaza:

- una propiedad `readonly` que no define el constructor: el Serializer nunca la escribiría, y el payload se perdería sin ningún error;
- `NotBlank` sin `allowNull: true`, o `NotNull`, en una propiedad sin valor por defecto: se rechazaría un campo ausente.

```
The constraint "Symfony\Component\Validator\Constraints\NotBlank" of "App\Dto\Book\UpdateBook::$title",
mapped by the #[Patch] route of "App\Controller\BookController::update()", rejects the requests that do not
hold this field. Use "NotBlank(allowNull: true)": a type that is not nullable already rejects null.
```

La comprobación cubre los controladores registrados como servicios y los handlers de las [rutas en los DTO](dto-routes.md). Un payload inicializado por su constructor sigue estando permitido, cuando la aplicación no necesita la diferencia.

## Leer el payload tú mismo

Leer una propiedad no inicializada lanza un `Error`. Sin ObjectMapper, compruébalo antes:

```php
$class = new \ReflectionClass($input);
if ($class->getProperty('subtitle')->isInitialized($input)) {
    $book->setSubtitle($input->subtitle);
}
```

## OpenAPI

En el [documento OpenAPI](openapi.md), el payload de una operación `#[Patch]` no tiene ninguna propiedad obligatoria. Una clase que también usa otra operación recibe un segundo esquema, con el sufijo `-Partial`, cuando las propiedades obligatorias difieren.

## Límites

- Solo los campos de primer nivel son parciales: un objeto anidado se reemplaza entero, a diferencia de [JSON Merge Patch][rfc7396].
- [JSON Patch][rfc6902], una lista de operaciones, no está soportado.
- XML no tiene `null`: un cliente que envía XML no puede borrar un campo.

El diseño se describe en el [ADR 0018](../../adr/0018-partial-updates.md).

[rfc7396]: https://www.rfc-editor.org/rfc/rfc7396
[rfc6902]: https://www.rfc-editor.org/rfc/rfc6902
