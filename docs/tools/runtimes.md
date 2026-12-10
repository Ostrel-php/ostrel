---
title: Runtimes and worker mode
description: Run Ostrel on php-fpm or FrankenPHP, including worker mode.
---

Ostrel runs on the usual Symfony runtimes, with nothing to configure:

- php-fpm behind nginx, or any other web server;
- [FrankenPHP][frankenphp], in classic mode;
- FrankenPHP in [worker mode][worker], where the application stays in memory between requests.

Each runtime is tested on every change, with PHP 8.4, 8.5 and 8.6.

## Worker mode

In worker mode, the kernel boots once and handles many requests: no bootstrap cost per request, but a value kept in memory by one request can be seen by the next one. Symfony Runtime detects worker mode by itself. With the official FrankenPHP image, start the worker with:

```bash
FRANKENPHP_CONFIG="worker ./public/index.php"
```

Symfony resets the services tagged `kernel.reset` between two requests.

### What Ostrel guarantees

Ostrel keeps nothing from one request to the next: negotiated format, status code, correlation identifier, pagination links, sort order, error scope and profiler data all belong to their request. This is enforced by three checks:

- scenarios sending successive requests to the same kernel, and checking that none inherits from the previous one;
- a test inspecting every Ostrel service: a property that can change is only allowed in a service reset between requests;
- the sandbox application, served in worker mode in CI, receiving alternating requests (error and success, XML and JSON, filtered and unfiltered lists).

The OpenAPI document is built once, at cache warmup, and shared by every request.

### Your own code

The same rules apply to your services:

- keep services stateless: no property written during a request;
- a service that must hold a value for one request implements `Symfony\Contracts\Service\ResetInterface`, and empties it in `reset()`;
- a static property may cache what derives from the code, such as reflection, never data of a request.

Controllers and handlers are services too: write the result of a request in a local variable, never in a property.

The design is described in [ADR 0004](../adr/0004-dual-runtime.md).

[frankenphp]: https://frankenphp.dev/
[worker]: https://frankenphp.dev/docs/worker/
