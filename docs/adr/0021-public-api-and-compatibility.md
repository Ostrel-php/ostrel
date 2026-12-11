# ADR 0021: Public API and backward compatibility

- **Status:** Accepted
- **Date:** 2026-12-11

## Context

Ostrel is at version 0.2.0. Before 1.0, a minor version may contain breaking changes ([changelog](../../CHANGELOG.md)). Version 1.0 needs a stable surface that applications can rely on, and a way to keep it stable.

Today, 28 of the 80 classes of `src/` are marked `@internal`, mostly in the maker. The others mix what applications use (attributes, `Page`, `QueryPaginator`) with plumbing (compiler passes, listeners, normalizers, argument resolvers) that nothing marks as such. All of them are `final`, abstract, interfaces or enums.

Measured on [`roave/backward-compatibility-check`][roave-bc] 8.27.0:

- It compares the code with the last `x.y.z` Git tag and reports each break.
- It ignores classes whose doc block contains `@internal`, read on the previous version.
- It runs on PHP 8.4 and 8.5 only, and outputs GitHub Actions annotations with `--format=github-actions`.

## Decision

### Public API

The public API is what the [user documentation](../reference/attributes.md) describes:

| Area | Covered |
|---|---|
| Attributes | `Ostrel\Attribute\*` and `Ostrel\Bridge\Doctrine\FilterBy`: names, arguments and their defaults |
| Values | `Pagination`, `Page`, `Sort`, `SortField`: constructors, properties and methods |
| Services | `QueryFilter`, `QueryPaginator`, `OpenApiProcessorInterface`, `OstrelBundle` |
| Configuration | Every key of the `ostrel` configuration, its type and its default |
| Commands | `ostrel:openapi:dump` and `ostrel:make:*`, with their arguments and options |
| Routing | The `ostrel.dto_routes` resource type |
| HTTP behavior | Query parameters (`page`, `itemsPerPage`, `sort`), the collection envelope, `Link` headers, status codes, and the members of problem responses |

Everything else is internal: service identifiers (`ostrel.*`), request attributes and route defaults (`_ostrel_*`), compiler passes, listeners, normalizers, argument resolvers, exceptions turned into `400` and `406` problems, the data collector and the classes behind the commands. Each internal class is marked `@internal`, so that PHPStan reports its use in applications.

Not covered:

- the code written by the maker: it belongs to the application once generated ([ADR 0017](0017-maker.md));
- the content of the OpenAPI document, which describes the routes more precisely over versions;
- the profiler panel;
- error messages and `detail` texts, which can be improved at any time.

### Compatibility rules

From version 1.0:

1. A minor or patch version never breaks the public API. Adding an optional argument at the end, a class or a configuration key with a default is allowed.
2. A feature is removed in a major version only, after one minor version where it triggers a deprecation through [`trigger_deprecation()`][deprecation-contracts]. The changelog lists it under "Deprecated".
3. Each major version comes with an `UPGRADE-x.0.md` file listing every break and the change to make.
4. Raising the minimum version of PHP, Symfony or Doctrine is not a break, as long as Composer resolves the constraints. It happens in minor versions only.

Before 1.0, a minor version may still break the public API. Each break is then listed in the changelog under "Changed" or "Removed", with the change to make.

### Checks

- A CI job runs `roave/backward-compatibility-check` against the last tag, on PHP 8.4. Before 1.0 it warns without failing; from 1.0 it blocks.
- A CI job installs the lowest versions allowed by `composer.json` (`composer update --prefer-lowest`) and runs the tests, so that the declared minimum versions are actually supported.

## Consequences

- Applications know which classes they can use. PHPStan warns them about internal ones.
- Internal code can be refactored freely, even after 1.0.
- Marking classes `@internal` after 0.2.0 does not hide them from the first check: the tool reads the previous version. Breaks reported against 0.2.0 on now internal classes are expected until the next tag.
- `symfony/deprecation-contracts` becomes a dependency once a feature is deprecated.

[roave-bc]: https://github.com/Roave/BackwardCompatibilityCheck
[deprecation-contracts]: https://github.com/symfony/deprecation-contracts
