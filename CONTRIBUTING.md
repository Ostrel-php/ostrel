# Contributing to Ostrel

Thank you for your interest in Ostrel. This guide explains how to set up the project and what is expected from a contribution.

## Requirements

- [Docker][docker] with the Compose plugin
- GNU Make

PHP, Composer and PostgreSQL run in containers: nothing else is needed on your machine.

## Getting started

```console
git clone git@github.com:ostrel-php/ostrel.git
cd ostrel
make up        # build and start the stack
make install   # install Composer dependencies (framework and sandbox)
make smoke     # check that the sandbox answers on http://localhost:8080 (/health, a DTO route and its errors, a paginated list)
```

Run `make` to list every available target.

## Repository layout

| Path | Content |
|---|---|
| `src/` | The framework (`ostrel-php/ostrel`) |
| `tests/` | Framework tests |
| `sandbox/` | Symfony application consuming the framework through a Composer path repository |
| `docker/` | Development image and server configuration |
| `docs/` | Documentation, architecture and ADRs[^adr] |
| `website/` | Documentation site, built from `docs/` ([ADR 0020][adr-0020]) |

## Runtime and PHP version

The local setup is configured in `.env`, created from `.env.dist` on the first `make` call.

| Variable | Values |
|---|---|
| `COMPOSE_FILE` | `compose.yaml:compose.frankenphp.yaml` (default) or `compose.yaml:compose.fpm.yaml` |
| `PHP_VERSION` | `8.4`, `8.5` or `8.6` (default) |
| `FRANKENPHP_CONFIG` | Set to `worker ./sandbox/public/index.php` to enable [FrankenPHP worker mode][frankenphp-worker] |

Run `make down up` after a change.

## Quality checks

Every contribution must pass the same checks as the CI:

```console
make lint   # syntax of the core code with the running PHP version
make cs     # coding standard (make cs-fix to fix)
make stan   # static analysis
make deps   # every package used by the code is declared in composer.json
make test   # test suite
make qa     # all of the above
```

The CI runs the test suite on PHP 8.4, 8.5 and 8.6, with both php-fpm and FrankenPHP.

Two more checks run in the CI ([ADR 0021][adr-0021]):

```console
make bc                                 # breaks of the public API since the last tag (PHP 8.4 or 8.5)
make install-lowest && make test        # test suite with the lowest dependency versions
```

`make bc` needs PHP 8.4 or 8.5: set `PHP_VERSION` in `.env`, then run `make down up`. It fails on any break of the public API since the last tag: a break waits for the next major version. After `make install-lowest`, `composer update` brings back the latest versions.

## Coding rules

- **PHP 8.4 syntax only in `src/`.** APIs of newer versions only come from the Symfony polyfills ([ADR 0003][adr-0003]).
- **License header.** Every PHP file starts with the MPL-2.0 notice; `make cs-fix` adds it.
- **Stateless services.** No mutable state may survive between two requests, as required by FrankenPHP worker mode ([ADR 0004][adr-0004]).
- **Tests.** Every change in behavior comes with tests.

## Commits

Commit messages follow [Conventional Commits][conventional-commits]:

```
feat(routing): add Patch attribute
fix(pagination): reject negative page numbers
docs: describe the sandbox setup
```

## Documentation

- English is the source of truth. Any change starts in English.
- `make docs` serves the documentation site on http://localhost:4321/ostrel/, `make docs-build` builds it and checks its links.
- Pages link to each other with relative links to `.md` files, which also work on GitHub.
- Translations (French, Spanish, Italian, German, Brazilian Portuguese) follow the rules of [ADR 0006][adr-0006]. `make docs-translations` lists the translations whose English page changed since their `source_blob`.
- Design documents (`docs/architecture.md`, `docs/roadmap.md`, `docs/adr/`) are written in English only.

## License

By contributing, you agree that your contributions are licensed under the [Mozilla Public License 2.0][license].

[^adr]: Architecture Decision Record: a short document capturing one design decision, its context and its consequences.

[docker]: https://docs.docker.com/get-started/get-docker/
[frankenphp-worker]: https://frankenphp.dev/docs/worker/
[conventional-commits]: https://www.conventionalcommits.org/en/v1.0.0/
[adr-0003]: docs/adr/0003-php-version-strategy.md
[adr-0004]: docs/adr/0004-dual-runtime.md
[adr-0006]: docs/adr/0006-documentation-localization.md
[adr-0020]: docs/adr/0020-documentation-site.md
[adr-0021]: docs/adr/0021-public-api-and-compatibility.md
[license]: LICENSE
