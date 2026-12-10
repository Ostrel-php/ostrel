# ADR 0002: DTO-first resources

- **Status:** Accepted
- **Date:** 2026-12-08

## Context

Exposing persistence entities directly couples the API contract to the database schema and makes input validation, versioning and security harder.

## Decision

Entities are never exposed directly. Requests are mapped to input DTOs[^dto] ([`#[MapRequestPayload]`, `#[MapQueryString]`][symfony-mapping]) and responses are built from output DTOs. Generated code from the maker follows the same rule.

## Consequences

- The API contract evolves independently from persistence.
- More classes to write; the maker mitigates this cost.
- DTOs benefit from modern PHP features (property hooks, asymmetric visibility, readonly defaults on PHP 8.6), which Ostrel must support when hydrating and serializing.

[^dto]: Data Transfer Object: a plain object carrying data across a boundary, here between HTTP and the application.

[symfony-mapping]: https://symfony.com/doc/current/controller.html#automatic-mapping-of-the-request
