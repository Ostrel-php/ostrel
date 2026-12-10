# ADR 0003: PHP version strategy

- **Status:** Accepted
- **Date:** 2026-12-08
- **Amended:** 2026-12-09 (minimum patch versions raised for security fixes)
- **Amended:** 2026-12-10 (version-specific implementations removed)

## Context

Symfony 8.2 requires PHP >= 8.4.1. [PHP 8.5][php85] and [PHP 8.6][php86] bring features Ostrel can benefit from. Two kinds of features must be handled differently:

- **New syntax** (pipe operator in 8.5, partial function application and readonly property defaults in 8.6) causes a parse error on older versions as soon as the file is loaded. It cannot be guarded by a runtime check.
- **New APIs** (functions, classes, enums, reflection methods) can be detected or polyfilled.

## Decision

1. **Minimum version:** PHP 8.4.28 or higher on the 8.4 branch, 8.5.13 or higher on the 8.5 branch, or PHP 8.6 (Composer constraint `~8.4.28 || ~8.5.13 || >=8.6`).
   Symfony 8.2 only requires PHP >= 8.4.1, but earlier patch versions are affected by the critical remote code execution vulnerabilities known as "PHP2Shell" (October 2026) and by the follow-up CVEs[^cve] fixed in the [security releases of November 19, 2026][php-changelog] (PHP-FPM request smuggling, session handler RCE[^rce], use-after-free bugs). A plain `>=8.4.28` constraint would still accept the vulnerable 8.5.0 to 8.5.12 releases, hence one minimum per branch.
2. **Core code uses PHP 8.4 syntax only.** Enforced in CI by linting `src/` under PHP 8.4 (`make lint`) and by static analysis configured for PHP 8.4.28.
3. **New APIs come exclusively from Symfony polyfills:** `symfony/polyfill-php85` and `symfony/polyfill-php86`. Ostrel does not write its own polyfills[^polyfill].
   See [symfony/polyfill-php85][polyfill85] and [symfony/polyfill-php86][polyfill86] for the covered APIs. APIs not covered by these packages (for example `\Time\Duration`) are not used.
4. **No version-specific code in the core.** The core only uses PHP 8.4 syntax and APIs, and the newer APIs provided by these polyfills. Other features of newer versions (syntax, methods added to native classes) are not used, not even behind a runtime check: Ostrel behaves the same on every supported version.
5. **User code may use any feature of the running PHP version.**

## Identified use cases

| Version | Feature | Use in Ostrel |
|---|---|---|
| 8.4 | Property hooks, asymmetric visibility, lazy objects | DTO support, lazy loading of relations |
| 8.5 | `array_first()`, `array_last()` (polyfilled) | Core code |
| 8.5 | `#[\NoDiscard]` (stub polyfilled, enforced on 8.5+) | Immutable value objects |
| 8.5 | Pipe operator, closures in constant expressions | User code only |
| 8.6 | `\SortDirection` (polyfilled) | Sorting API typed directly with the native enum |
| 8.6 | `clamp()` (polyfilled) | Pagination limits |
| 8.6 | Readonly property defaults | User DTOs |

## Consequences

- A single codebase supports PHP 8.4 to 8.6, without version checks.
- CI must run on PHP 8.4, 8.5 and 8.6.
- A feature that polyfills cannot provide waits until the minimum PHP version includes it.

[^cve]: Common Vulnerabilities and Exposures: the public catalogue of identifiers assigned to security vulnerabilities.
[^rce]: Remote Code Execution: an attacker runs arbitrary code on the server.
[^polyfill]: A polyfill is userland code providing a function or class that is native only in newer PHP versions, defined only when the native one is missing.

[php85]: https://www.php.net/releases/8.5/en.php
[php86]: https://www.php.net/releases/8.6/en.php
[php-changelog]: https://www.php.net/ChangeLog-8.php
[polyfill85]: https://github.com/symfony/polyfill-php85
[polyfill86]: https://github.com/symfony/polyfill-php86
