---
title: Atributos y clases
description: Todos los atributos de Ostrel, con sus argumentos, y las clases que un controlador recibe o devuelve.
source_blob: fb9e437aa234
---

## Atributos de ruta

`#[Get]`, `#[Post]`, `#[Put]`, `#[Patch]` y `#[Delete]`, en `Ostrel\Attribute`, declaran una ruta con un método HTTP fijo. Se colocan en un método de controlador, en una clase de controlador para un controlador invocable, o en un DTO de entrada con `handler`. Son repetibles.

Aceptan los argumentos del atributo [`#[Route]`][symfony-route] de Symfony, salvo `methods`, y además:

| Argumento | Tipo | Significado |
|---|---|---|
| `status` | `?int` | Código de estado de la respuesta. Consulta [Respuestas y formatos](../guides/responses.md#código-de-estado) |
| `handler` | `?class-string` | Clase invocable que gestiona una ruta declarada en un DTO. Solo se permite en una clase. Consulta [Rutas en los DTO](../guides/dto-routes.md) |

Los argumentos de Symfony: `path`, `name`, `requirements`, `options`, `defaults`, `host`, `schemes`, `condition`, `priority`, `locale`, `format`, `utf8`, `stateless`, `firewall`, `env` y `alias`.

## `#[GetList]`

Una ruta `GET` que devuelve una colección. Acepta los argumentos de los atributos de ruta, y además:

| Argumento | Tipo | Por defecto | Significado |
|---|---|---|---|
| `pagination` | `bool\|'cursor'` | `true` | `true` para números de página, `'cursor'` para cursores, `false` para ninguna |
| `itemsPerPage` | `?int` | `ostrel.pagination.items_per_page` | Tamaño de página cuando el cliente no indica ninguno |
| `sortable` | `list<string>` | `[]` | Campos por los que el cliente puede ordenar |
| `defaultSort` | `?string` | `null` | Orden cuando el cliente no indica ninguno, como `-year,title`. Solo campos ordenables |

Un valor no válido, como un tamaño de página inferior a 1 o un orden por defecto sobre un campo no ordenable, se rechaza al leer el atributo. Consulta [Colecciones](../guides/collections.md).

## `#[MapFilter]`

En el argumento de filtro de una ruta de colección. Es el `#[MapQueryString]` de Symfony, con los mismos argumentos, salvo que `validationFailedStatusCode` vale `400` por defecto en lugar de `404`.

| Argumento | Tipo | Por defecto |
|---|---|---|
| `serializationContext` | `array` | `[]` |
| `validationGroups` | `string\|GroupSequence\|Closure\|array\|null` | `null` |
| `resolver` | `class-string` | `RequestPayloadValueResolver::class` |
| `validationFailedStatusCode` | `int` | `400` |
| `key` | `?string` | `null` |
| `mapWhenEmpty` | `bool` | `false` |

## `#[Problem]`

En una clase de excepción, declara su tipo de problema [RFC 9457][rfc9457]. Lo heredan las subclases.

| Argumento | Tipo | Por defecto | Significado |
|---|---|---|---|
| `type` | `?string` | `about:blank` | URI que identifica el tipo de problema |
| `title` | `?string` | La frase de motivo del estado | Resumen breve del tipo de problema |
| `status` | `?int` | El estado de la excepción | Código de estado; `framework.exceptions` tiene prioridad |

El mensaje de la excepción se convierte en `detail`, y sus propiedades públicas en miembros de extensión, salvo `instance`. Consulta [Errores](../guides/errors.md).

## `#[ApiDoc]`

En un método de controlador, una clase de controlador o un DTO que declara rutas, completa la descripción OpenAPI. El método tiene prioridad sobre la clase.

| Argumento | Tipo | Por defecto |
|---|---|---|
| `summary` | `?string` | El primer párrafo del PHPDoc |
| `description` | `?string` | Los párrafos siguientes del PHPDoc |
| `tags` | `?list<string>` | El nombre corto del controlador o del DTO |
| `deprecated` | `?bool` | La etiqueta `@deprecated` del PHPDoc |
| `problems` | `list<class-string<Throwable>>` | `[]` |

Consulta [OpenAPI](../guides/openapi.md).

## `#[ApiVersion]`

En una clase de controlador, un método de controlador o un DTO que declara rutas, sirve las rutas en una o varias versiones de la API, bajo el prefijo de cada versión. El método tiene prioridad sobre la clase.

| Argumento | Tipo | Significado |
|---|---|---|
| `...$versions` | `string` | Una o varias versiones, compuestas de letras, dígitos, `.`, `_` y `-` |

Consulta [Versiones de la API](../guides/versioning.md).

## `#[FilterBy]`

En `Ostrel\Bridge\Doctrine`. En una propiedad de un DTO de filtro, indica a `QueryFilter` cómo compararla.

| Argumento | Tipo | Por defecto | Significado |
|---|---|---|---|
| `operator` | `FilterOperator` | `FilterOperator::Equal` | `Equal`, `GreaterThan`, `GreaterThanOrEqual`, `LessThan`, `LessThanOrEqual`, `Contains`, `StartsWith` |
| `field` | `?string` | El nombre de la propiedad | Campo de la entidad raíz, o ruta DQL como `a.name` |
| `apply` | `bool` | `true` | `false` deja la propiedad a la aplicación |

Consulta [Listas con el bridge](../doctrine/lists.md).

## Argumentos del controlador

| Clase | Disponible en | Contenido |
|---|---|---|
| `Ostrel\Pagination\Pagination` | Rutas `#[GetList]` paginadas por número de página | `page`, `itemsPerPage`, `offset()`, `limit()` |
| `Ostrel\Pagination\CursorPagination` | Rutas `#[GetList]` con `pagination: 'cursor'` | `cursor`, `null` para la primera página, e `itemsPerPage` |
| `Ostrel\Sorting\Sort` | Rutas `#[GetList]` con campos `sortable` | Una lista de `SortField`, cada uno con un `field` y una `\SortDirection`; `direction($field)`, `isEmpty()` |

Pedir uno de ellos en otra ruta es un error.

## Resultados

`Ostrel\Pagination\Page`, devuelto por las rutas `#[GetList]` paginadas:

| Miembro | Significado |
|---|---|
| `new Page($items, $pagination, $totalItems = null)` | Una página, con o sin total |
| `Page::fromArray($items, $pagination)` | Recorta una lista que está en memoria |
| `withItems($items)` | La misma página con otros elementos, como DTO de salida |
| `items`, `pagination`, `totalItems` | Los elementos, la paginación y el total |
| `totalPages()`, `hasPrevious()`, `hasNext()` | Calculados a partir de lo anterior |

`Page` es genérica: `@return Page<BookView>` indica a OpenAPI el tipo de los elementos.

`Ostrel\Pagination\CursorPage`, devuelto por las rutas con `pagination: 'cursor'`, también es genérica:

| Miembro | Significado |
|---|---|
| `new CursorPage($items, $pagination, $next = null, $previous = null)` | Una página, con los cursores de las páginas siguiente y anterior |
| `withItems($items)` | La misma página con otros elementos, como DTO de salida |
| `items`, `pagination`, `next`, `previous` | Los elementos, la paginación y los cursores, `null` cuando no existe esa página |

## Servicios

| Servicio | Uso |
|---|---|
| `Ostrel\Bridge\Doctrine\QueryFilter` | `apply(QueryBuilder $query, object $filter)`: añade las condiciones de un DTO de filtro |
| `Ostrel\Bridge\Doctrine\QueryPaginator` | `paginate(QueryBuilder $query, Pagination $pagination, ...)`: ordena, pagina y mapea una consulta. `paginateByCursor(QueryBuilder $query, CursorPagination $pagination, ...)` hace lo mismo con un cursor |
| `Ostrel\OpenApi\OpenApiProcessorInterface` | Lo implementan tus servicios para modificar el documento OpenAPI |
| `Ostrel\Security\UnauthorizedHandler` | Punto de entrada y failure handler de un firewall de Symfony Security, que responde a los `401` como problemas. Se registra como `ostrel.security.unauthorized_handler` cuando `symfony/security-http` está instalado, consulta [Autenticación](../cookbook/authentication.md) |

`Ostrel\Security\UnauthorizedException`, el problema `401` que lanza, se puede listar en `#[ApiDoc(problems: [...])]`.

## Comandos

| Comando | Uso |
|---|---|
| `ostrel:openapi:dump` | Escribe el documento OpenAPI. Opciones: `--format=json\|yaml`, `--output=<file>`, `--api-version=<version>` |
| `ostrel:make:*` | Generan código, consulta [Comandos maker](../tools/maker.md) |

## Compatibilidad

Los atributos, clases y servicios de esta página, `Ostrel\OstrelBundle`, las claves de [configuración](../configuration.md) y los comandos forman la API pública de Ostrel. El comportamiento HTTP también forma parte de ella: parámetros de consulta, envoltorio de las colecciones, cabeceras `Link`, códigos de estado y miembros de las respuestas de problema.

A partir de la versión 1.0, una versión menor nunca rompe la API pública. Una funcionalidad solo se elimina en una versión mayor, después de una versión menor en la que provoca una deprecación. Antes de la 1.0, una versión menor todavía puede romperla: el changelog indica entonces qué cambiar.

Todas las demás clases están marcadas `@internal`, y PHPStan señala su uso en tu código. No están cubiertos: el código escrito por el maker, que pertenece a tu aplicación, el contenido del documento OpenAPI, el panel del profiler y los mensajes de error.

La política se describe en el [ADR 0021](../../adr/0021-public-api-and-compatibility.md).

[symfony-route]: https://symfony.com/doc/current/routing.html
[rfc9457]: https://www.rfc-editor.org/rfc/rfc9457
