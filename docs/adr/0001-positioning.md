# ADR 0001: Positioning: explicit controllers and code generation

- **Status:** Accepted
- **Date:** 2026-12-08

## Context

[FOSRestBundle][fosrest] leaves most of the API tooling (OpenAPI, pagination, errors) to the developer. [API Platform][apiplatform] provides that tooling but relies on a runtime resource layer (metadata, state providers and processors, extensions) that is hard to follow and debug.

## Decision

Ostrel keeps controllers explicit and hand-written. The framework provides the tooling around controllers. Productivity features such as CRUD scaffolding are delivered as code generation (`make:` commands) producing plain PHP that the developer owns, never as runtime generation.

## Consequences

- A request can be traced from the controller with a debugger, without framework internals in between.
- Scaffolded code must be maintained by the developer once generated.
- Ostrel must not introduce a runtime resource layer, even optionally.

[fosrest]: https://github.com/FriendsOfSymfony/FOSRestBundle
[apiplatform]: https://api-platform.com/
