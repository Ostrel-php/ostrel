---
title: Web Profiler
description: See which rule produced the format, the status and the problem of a response.
---

Ostrel takes several decisions between the route and the response: the format, the status code, the page, the sort order, the problem. When a response is not the expected one, the Ostrel panel of the [Symfony profiler][profiler] shows which rule produced it, and what the controller returned.

The panel appears as soon as the profiler is installed, in the environments where it is enabled:

```bash
composer require --dev symfony/profiler-pack
```

There is no Ostrel option: the panel follows `framework.profiler`.

## Opening the panel

An API has no HTML page to show the toolbar. Each profiled response carries an `X-Debug-Token-Link` header with the address of its profile:

```bash
curl -si 'https://localhost/books?sort=-year' | grep -i x-debug-token-link
```

Open it, then select the **Ostrel** panel. The last requests are also listed at `/_profiler`.

## What it shows

| Section | Content |
|---|---|
| Route | The name, the attribute and the controller, or the DTO and its handler. For `#[GetList]`: pagination (by page number or by cursor), page size, sortable fields and default sort. The [API version](../guides/versioning.md) and its deprecation |
| Content negotiation | The `Accept` header received, the enabled media types, the selected format, and whether the route fixed it |
| Status | The status code and its source: the `status` of the route, an explicit `#[Serialize]`, the `204` of a `null` result, the default `200`, a `Response` returned by the controller, or an error |
| Collection | The page, the page size and the total, or the cursor received and whether a next or previous page exists; the sort order applied, and the filter DTO with its values |
| Controller result | The value returned by the controller, before mapping, envelope and serialization, with the target class of `map` |
| Problem | The type, title, status and `instance` of the problem, the class of the exception, and where its status comes from: `framework.exceptions`, `#[Problem]`, the exception itself or the default `500` |

The `instance` shown for a problem is the correlation identifier the client received: use it to find the profile of an error reported by a client during development.

## Limits

- With `map`, the result shown is the source object, often an entity, not the output DTO.
- A controller returning a `Response` has no result to show: the panel says so.
- The result may hold sensitive data, such as the password hash of an entity, written to the profiler storage. Like the rest of the profiler, never enable it in production.

The design is described in [ADR 0016](../adr/0016-web-profiler-panel.md).

[profiler]: https://symfony.com/doc/current/profiler.html
