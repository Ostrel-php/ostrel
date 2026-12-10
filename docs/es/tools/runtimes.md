---
title: Runtimes y modo worker
description: Ejecuta Ostrel en php-fpm o FrankenPHP, incluido el modo worker.
source_blob: 0ef766b2090c
---

Ostrel funciona en los runtimes habituales de Symfony, sin nada que configurar:

- php-fpm detrás de nginx, o de cualquier otro servidor web;
- [FrankenPHP][frankenphp], en modo clásico;
- FrankenPHP en [modo worker][worker], donde la aplicación permanece en memoria entre peticiones.

Cada runtime se prueba en cada cambio, con PHP 8.4, 8.5 y 8.6.

## Modo worker

En modo worker, el kernel arranca una sola vez y gestiona muchas peticiones: no hay coste de arranque por petición, pero un valor que una petición guarda en memoria puede verlo la siguiente. Symfony Runtime detecta el modo worker por sí mismo. Con la imagen oficial de FrankenPHP, inicia el worker con:

```bash
FRANKENPHP_CONFIG="worker ./public/index.php"
```

Symfony reinicia los servicios etiquetados con `kernel.reset` entre dos peticiones.

### Lo que garantiza Ostrel

Ostrel no conserva nada de una petición a la siguiente: el formato negociado, el código de estado, el identificador de correlación, los enlaces de paginación, el orden, el alcance de los errores y los datos del profiler pertenecen a su petición. Esto lo aseguran tres comprobaciones:

- escenarios que envían peticiones sucesivas al mismo kernel y comprueban que ninguna hereda nada de la anterior;
- un test que inspecciona todos los servicios de Ostrel: una propiedad que puede cambiar solo se permite en un servicio que se reinicia entre peticiones;
- la aplicación sandbox, servida en modo worker en la CI, que recibe peticiones alternas (error y éxito, XML y JSON, listas con y sin filtros).

El documento OpenAPI se construye una sola vez, durante el calentamiento de la caché, y lo comparten todas las peticiones.

### Tu propio código

Las mismas reglas se aplican a tus servicios:

- mantén los servicios sin estado: ninguna propiedad escrita durante una petición;
- un servicio que deba guardar un valor durante una petición implementa `Symfony\Contracts\Service\ResetInterface` y lo vacía en `reset()`;
- una propiedad estática puede almacenar en caché lo que se deriva del código, como la reflexión, nunca datos de una petición.

Los controladores y los handlers también son servicios: escribe el resultado de una petición en una variable local, nunca en una propiedad.

El diseño se describe en el [ADR 0004](../../adr/0004-dual-runtime.md).

[frankenphp]: https://frankenphp.dev/
[worker]: https://frankenphp.dev/docs/worker/
