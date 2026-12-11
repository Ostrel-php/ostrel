# Ostrel Roadmap

## Phase 0: Design

- [x] Positioning and guiding principles
- [x] PHP version strategy (8.4.28+, 8.5.13+ or 8.6, Symfony polyfills for 8.5 and 8.6)
- [x] Dual runtime strategy (FrankenPHP and php-fpm + nginx)
- [x] Routing strategy (Symfony `#[Route]` and Ostrel HTTP verb attributes)
- [x] Name and package: Ostrel, `ostrel-php/ostrel`
- [x] Documentation localization strategy (en, fr, es, it, de, pt-BR)
- [x] GitHub organization and repository

## Phase 1: Foundations

- [x] Git repository initialized
- [x] README (en, fr, es, it, de, pt-BR)
- [x] License (MPL-2.0)
- [x] Contribution guidelines
- [x] Multi-stage `Dockerfile` (targets `frankenphp` and `fpm`, `PHP_VERSION` build argument)
- [x] `compose.yaml`, `compose.frankenphp.yaml`, `compose.fpm.yaml`, PostgreSQL with health check
- [x] `composer.json` for `ostrel-php/ostrel` with Symfony 8.2 and polyfills
- [x] Sandbox Symfony application consuming the package
- [x] Quality tooling: PHPUnit, PHPStan (PHP 8.4.28 target), coding standard
- [x] CI matrix: PHP 8.4 / 8.5 / 8.6 by fpm / frankenphp / frankenphp worker mode

## Phase 2: Core (MVP)

- [x] Proof of concept: Ostrel routing attributes extending Symfony `Route`
- [x] Routing attributes `#[Get]`, `#[Post]`, `#[Put]`, `#[Patch]`, `#[Delete]`
- [x] Routes declared on input DTOs with an explicit handler ([ADR 0008](adr/0008-dto-routes.md))
- [x] View layer: implicit serialization, `status` argument, content negotiation (JSON, XML), entity guard ([ADR 0009](adr/0009-view-layer.md))
- [x] RFC 9457 Problem Details error handling: `#[Problem]`, correlation identifier, validation ([ADR 0010](adr/0010-error-handling.md))
- [x] Collections and pagination: `#[GetList]`, `Pagination` resolver, `Page<T>` ([ADR 0011](adr/0011-collections-and-pagination.md))
- [x] Filtering and sorting: filter DTOs with `#[MapFilter]`, `Sort` with `\SortDirection`, reserved parameters check ([ADR 0013](adr/0013-filtering-and-sorting.md))
- [x] OpenAPI 3.1 generation at cache warmup, constraints translated to JSON Schema ([ADR 0014](adr/0014-openapi.md))
- [x] Per-feature configuration toggles: `view`, `errors`, `openapi` ([ADR 0015](adr/0015-feature-toggles-and-flex-recipe.md))
- [x] Flex recipe in the Ostrel recipe repository: bundle registration, configuration with its defaults, DTO routes import ([ADR 0015](adr/0015-feature-toggles-and-flex-recipe.md))
- [x] Worker mode state leak detection: scenarios, structural guard, worker mode in CI ([ADR 0004](adr/0004-dual-runtime.md))
- [x] Web profiler panel: route kind, content negotiation, status source, controller result, collection, problem details and correlation identifier ([ADR 0016](adr/0016-web-profiler-panel.md))

## Phase 3: Maker

- [x] Partial updates: `PATCH` DTOs, compile-time check, OpenAPI schema ([ADR 0018](adr/0018-partial-updates.md))
- [x] `ostrel:make:controller` ([ADR 0017](adr/0017-maker.md))
- [x] `ostrel:make:dto` and `ostrel:make:filter`
- [x] `ostrel:make:handler`, for routes declared on DTOs
- [x] `ostrel:make:crud`, from a Doctrine entity

## First release: 0.1.0

- [x] Installation and generated CRUD checked in a new Symfony application
- [x] README and changelog
- [x] README translations
- [x] Tag and GitHub release
- [x] Publication on Packagist

## Phase 4: Bridges

- [x] Doctrine bridge: `QueryPaginator` ([ADR 0019](adr/0019-doctrine-bridge.md))
- [x] Doctrine bridge: `QueryFilter` and `#[FilterBy]`
- [x] Doctrine bridge: out of range identifiers, OpenAPI description of entity arguments, entity guard on every mapping
- [x] `ostrel:make:crud` based on the bridge
- [x] Release 0.2.0

## Phase 5: Documentation

- [x] Documentation site generator: Starlight on GitHub Pages ([ADR 0020](adr/0020-documentation-site.md))
- [x] Site configuration (six locales), link check and publication workflow
- [x] User documentation (English): guides, Doctrine, tools and reference
- [x] CI check for outdated translations (`source_blob`)
- [x] Translations: fr, es, it, de, pt-BR

## Phase 6: Toward 1.0

- [x] Public API and backward compatibility promise ([ADR 0021](adr/0021-public-api-and-compatibility.md)), internal classes marked `@internal`
- [x] Backward compatibility check in CI, against the last tag
- [x] CI job with the lowest dependency versions
- [ ] Upgrade guide (`UPGRADE-x.0.md`) and "Deprecated" section in the changelog
- [x] Cursor pagination ([ADR 0022](adr/0022-cursor-pagination.md), deferred by [ADR 0011](adr/0011-collections-and-pagination.md))
- [x] Cookbook: authentication, file uploads
- [x] API versioning by path, enabled by `#[ApiVersion]` ([ADR 0023](adr/0023-api-versioning.md)): one OpenAPI document per version, deprecation headers
- [x] Authentication errors (`401`) answered as problems ([ADR 0024](adr/0024-authentication-problems.md))
- [x] OpenAPI description of `#[MapUploadedFile]`: `multipart/form-data` request body and `422` response
- [x] `#[ApiDoc(problems: ...)]`: report the exceptions whose status cannot be known
- [ ] Release 0.3.0
- [ ] Release 1.0.0, when the API is ready

Candidate, to be decided by an ADR: conditional requests (`ETag`, `If-None-Match`, `If-Match`).
