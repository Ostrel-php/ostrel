---
title: Web Profiler
description: Descubre qué regla ha producido el formato, el estado y el problema de una respuesta.
source_blob: 96136af2e91d
---

Ostrel toma varias decisiones entre la ruta y la respuesta: el formato, el código de estado, la página, el orden, el problema. Cuando una respuesta no es la esperada, el panel de Ostrel del [profiler de Symfony][profiler] muestra qué regla la ha producido y qué devolvió el controlador.

El panel aparece en cuanto el profiler está instalado, en los entornos donde está activado:

```bash
composer require --dev symfony/profiler-pack
```

No hay ninguna opción de Ostrel: el panel sigue a `framework.profiler`.

## Abrir el panel

Una API no tiene ninguna página HTML en la que mostrar la barra de herramientas. Cada respuesta perfilada lleva una cabecera `X-Debug-Token-Link` con la dirección de su perfil:

```bash
curl -si 'https://localhost/books?sort=-year' | grep -i x-debug-token-link
```

Ábrela y selecciona el panel **Ostrel**. Las últimas peticiones también se listan en `/_profiler`.

## Qué muestra

| Sección | Contenido |
|---|---|
| Ruta | El nombre, el atributo y el controlador, o el DTO y su handler. Para `#[GetList]`: paginación (por número de página o por cursor), tamaño de página, campos ordenables y orden por defecto. La [versión de la API](../guides/versioning.md) y su deprecación |
| Negociación de contenido | La cabecera `Accept` recibida, los tipos de medio activados, el formato seleccionado y si la ruta lo fijó |
| Estado | El código de estado y su origen: el `status` de la ruta, un `#[Serialize]` explícito, el `204` de un resultado `null`, el `200` por defecto, una `Response` devuelta por el controlador, o un error |
| Colección | La página, el tamaño de página y el total, o el cursor recibido y si existe una página siguiente o anterior; el orden aplicado, y el DTO de filtro con sus valores |
| Resultado del controlador | El valor devuelto por el controlador, antes del mapeo, el envoltorio y la serialización, con la clase de destino de `map` |
| Problema | El tipo, el título, el estado y el `instance` del problema, la clase de la excepción, y de dónde viene su estado: `framework.exceptions`, `#[Problem]`, la propia excepción o el `500` por defecto |

El `instance` mostrado para un problema es el identificador de correlación que recibió el cliente: úsalo para encontrar el perfil de un error notificado por un cliente durante el desarrollo.

## Límites

- Con `map`, el resultado mostrado es el objeto de origen, a menudo una entidad, no el DTO de salida.
- Un controlador que devuelve una `Response` no tiene ningún resultado que mostrar: el panel lo indica.
- El resultado puede contener datos sensibles, como el hash de la contraseña de una entidad, escritos en el almacenamiento del profiler. Como el resto del profiler, no lo actives nunca en producción.

El diseño se describe en el [ADR 0016](../../adr/0016-web-profiler-panel.md).

[profiler]: https://symfony.com/doc/current/profiler.html
