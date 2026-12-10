# ADR 0016: Web Profiler panel

- **Status:** Accepted
- **Date:** 2026-12-10

## Context

Ostrel takes several decisions between the route and the response: the negotiated format and the status code ([ADR 0009](0009-view-layer.md)), the rendered problem and its correlation identifier ([ADR 0010](0010-error-handling.md)), the effective pagination ([ADR 0011](0011-collections-and-pagination.md)) and sort order ([ADR 0013](0013-filtering-and-sorting.md)). When a response is not the expected one, nothing shows which rule produced it, nor whether the controller or the view layer is at fault.

The [Symfony profiler][profiler] accepts custom panels through [data collectors][data-collector]. Their base class comes from FrameworkBundle, already required by Ostrel; displaying them requires WebProfilerBundle and Twig, which an API does not need in production.

## Decision

### Panel

An "Ostrel" panel describes the requests handled by Ostrel routes, and the errors rendered as problems:

- **Route:** its kind (controller, or input DTO with its handler) and, for `#[GetList]`, the pagination, page size and sortable fields.
- **Negotiation:** the `Accept` header received, the enabled formats, the selected format and media type, and whether the route fixed the format.
- **Status:** its value and its source: the `status` argument of the route, the code of an explicit `#[Serialize]`, the implicit `204` of a `null` result, the default `200`, the `Response` returned by the controller, or an error.
- **Controller result:** the value returned by the controller or handler, before mapping, envelope and serialization, and the target class of `map`.
- **Collection:** the effective page, page size and total, the applied sort order, and the filter DTO with its values.
- **Problem:** its type, title, status and `instance`, the class of the exception, and the origin of the status (`framework.exceptions`, `#[Problem]`, the exception itself, or the default `500`). The members are read from the response, as the client received them.

A toolbar item shows the status and the selected media type, with the `instance` of a problem, and links to the panel. It is hidden when the panel has nothing to show.

### Collecting

- The view layer records the source of the status in a request attribute, `_ostrel_status_source`. The collector reads the other data from the request, the response and the exception.
- The collector also listens to the kernel events, to capture what neither the request nor the response holds: the sort order and filters once the arguments are resolved, the controller result right before the view layer, which replaces the result of collections by their envelope, and the exception before its conversion to an HTTP exception. It is only registered with the profiler: nothing is retained in production.
- The result is copied with `symfony/var-dumper` when it is captured, so that later changes do not alter it. The copy keeps nested objects, unlike the default one of data collectors, and limits the number of items and the length of strings to 1000. It must neither initialize lazy objects nor consume generators.
- `symfony/var-dumper`, already installed by `symfony/error-handler`, is declared in `require`.

Limits:

- With `map`, the captured value is the source object, often an entity, not the output DTO: Symfony maps single objects inside its own listener.
- A controller returning a `Response` does not trigger `kernel.view`: the panel says so instead of showing a result.

### Optional integration

The collector is only registered when the `profiler` service exists. The Twig templates are shipped in `templates/`. `symfony/web-profiler-bundle` and `symfony/twig-bundle` are development dependencies, constrained by `conflict` like the other optional integrations. There is no Ostrel option: the panel follows `framework.profiler`.

### Worker mode

The collector is reset between requests by the profiler, and the captured data is held in a `WeakMap` keyed by the request, so that it does not outlive it. A scenario of the leak detection suite ([ADR 0004](0004-dual-runtime.md)) covers two successive profiled requests.

### Tests

A test environment with the profiler enabled checks the data collected for each case, and renders the toolbar item and the panel with Twig.

## Consequences

- A developer sees which rule produced the format, the status and the problem of a response, and what the controller returned.
- Applications without the profiler pay nothing but one request attribute.
- The captured result may contain sensitive data, such as the password hash of an entity, written to the profiler storage. Like the rest of the profiler, the panel must not be enabled in production.

[profiler]: https://symfony.com/doc/current/profiler.html
[data-collector]: https://symfony.com/doc/current/profiler.html#creating-a-data-collector
