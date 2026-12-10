# ADR 0012: JSON-LD and Hydra

- **Status:** Rejected
- **Date:** 2026-12-09

## Context

[JSON-LD][json-ld] support was planned as a response format next to JSON and XML ([ADR 0009](0009-view-layer.md)), with collections following the [Hydra Core Vocabulary][hydra] ([ADR 0011](0011-collections-and-pagination.md)).

A meaningful JSON-LD document carries a `@context` (the vocabulary giving meaning to the properties), a `@type` and an `@id` (the IRI of the resource). Ostrel knows none of them: API Platform derives them from its runtime resource layer, which [ADR 0001](0001-positioning.md) rules out. The design studied to support it required:

- an attribute on every output DTO, declaring its type and the route giving its IRI;
- IRI generation from routes and DTO properties;
- a configurable vocabulary and the Hydra context in every response;
- a projection of `Page` into Hydra collections (`member`, `totalItems`, `view`);
- dedicated headers on error responses, a dedicated encoder and decoder.

## Decision

Ostrel does not support JSON-LD nor Hydra. The view layer keeps JSON and XML.

- **Limited benefit.** Common API clients (front-end applications, generated SDKs, integration tools) consume plain JSON described by OpenAPI, which is on the roadmap. The main consumers of Hydra are the tools of API Platform itself. The most widespread use of JSON-LD, schema.org metadata for search engines, lives in HTML pages rather than in APIs.
- **Significant cost.** The items listed above add declarations for developers and code to test on every supported runtime and PHP version, then to maintain.
- **Unstable target.** Hydra is a W3C Community Group draft, not a W3C Recommendation; its specification describes itself as incomplete.
- **Positioning.** JSON-LD and Hydra are the hallmark of API Platform. Leaving them out keeps Ostrel lighter and easier to follow, as stated in ADR 0001.

`application/ld+json` stays unsupported: such a request is answered with `406 Not Acceptable` like any other media type that is not enabled.

## Consequences

- No additional declaration on output DTOs.
- Clients needing linked data must convert the JSON responses themselves.
- The question can be reopened if a concrete consumer of linked data appears. The negotiation of ADR 0009 is the extension point: a new format adds media types to the negotiator and an encoder to the serializer.

[json-ld]: https://www.w3.org/TR/json-ld11/
[hydra]: https://www.hydra-cg.com/spec/latest/core/
