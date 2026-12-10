# ADR 0004: Dual runtime: FrankenPHP and php-fpm + nginx

- **Status:** Accepted
- **Date:** 2026-12-08
- **Amended:** 2026-12-09 (leak detection suite, structural guard, worker mode in CI, static caches)

## Context

Ostrel users deploy on [FrankenPHP][frankenphp] (including [worker mode][frankenphp-worker], where the kernel is kept in memory across requests) or on the classic php-fpm + nginx stack. Worker mode exposes any state leaking between requests.

## Decision

- Ostrel supports both runtimes as first-class targets.
- Services are stateless. Services that must hold per-request state implement [`Symfony\Contracts\Service\ResetInterface`][reset-interface] and are tagged `kernel.reset`.
- Static properties are only allowed as caches of data derived from the code (attributes, reflection), never from a request.
- A single multi-stage `Dockerfile` with two targets: `frankenphp` (based on the official FrankenPHP image) and `fpm` (based on the official php-fpm image). Since their base images differ, the targets cannot share a common stage; they install the same PHP extensions and copy the same PHP configuration (`docker/php/conf.d/`). The PHP version is a build argument (`PHP_VERSION`, default `8.6`).
- Docker Compose: `compose.yaml` holds the shared services (application, PostgreSQL with a `pg_isready` health check and a named volume). `compose.frankenphp.yaml` and `compose.fpm.yaml` (which adds nginx) are overrides selected through `COMPOSE_FILE` in `.env`.
- CI runs the test suite on a matrix of PHP version (8.4, 8.5, 8.6) and runtime: `fpm`, `frankenphp` (classic mode) and `frankenphp-worker` (worker mode, `FRANKENPHP_CONFIG=worker ./sandbox/public/index.php`).

### Leak detection

- **Scenarios:** a test suite (`tests/Worker/`) sends successive requests to the same kernel, which resets its services between main requests like the FrankenPHP worker runner of Symfony Runtime. Each scenario checks that a request inherits nothing from the previous one: correlation identifiers, negotiated format, status code, pagination links, sort order, error scope, OpenAPI document.
- **Structural guard:** a test inspects every Ostrel service of the compiled container. A property that is not `readonly` is only allowed in a service tagged `kernel.reset`; a static property is only allowed when listed, with the code-derived data it caches. A new stateful service fails this test even without a dedicated scenario.
- **Real worker mode:** on the `frankenphp-worker` runtime, `make smoke-worker` sends alternating requests (error and success, XML and JSON, filtered and unfiltered lists) to the sandbox served in worker mode with a single worker, so that every request goes through the same kernel, and checks each response. A request counter on the health endpoint of the sandbox proves that the kernel stays in memory.

## Consequences

- No runtime-specific code in the core.
- Contributors must keep services stateless; the scenarios, the structural guard and the worker mode job enforce it.
- The CI matrix is larger (9 combinations).

[frankenphp]: https://frankenphp.dev/
[frankenphp-worker]: https://frankenphp.dev/docs/worker/
[reset-interface]: https://github.com/symfony/contracts/blob/main/Service/ResetInterface.php
