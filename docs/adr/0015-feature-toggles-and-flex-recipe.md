# ADR 0015: Feature toggles and Flex recipe

- **Status:** Accepted
- **Date:** 2026-12-09

## Context

Every Ostrel feature is active as soon as the bundle is registered. Some applications want only part of it: return their own `Response` objects without the view layer ([ADR 0009](0009-view-layer.md)), keep the Symfony error pages or their own error format ([ADR 0010](0010-error-handling.md)), or skip the OpenAPI generation at cache warmup ([ADR 0014](0014-openapi.md)).

Installing Ostrel should also create its configuration, like other Symfony bundles do with [Symfony Flex][flex] recipes. The [contributed recipes repository][recipes-contrib] only accepts packages under the MIT or BSD license; Ostrel is under MPL-2.0 ([ADR 0007](0007-license.md)). Flex also reads recipes from [custom repositories][flex-private], declared in the `extra.symfony.endpoint` setting of the application.

## Decision

### Toggles

Three features can be disabled, each with the standard Symfony `enabled` key, `true` by default:

```yaml
ostrel:
    view:
        enabled: true      # implicit serialization, content negotiation, "status" argument
    errors:
        enabled: true      # RFC 9457 problem details, #[Problem], correlation identifier
    openapi:
        enabled: true      # generation at cache warmup, dump command, route at "path"
```

`errors: false` is accepted as a shorthand for `errors: { enabled: false }`, as for every Symfony toggle.

The other features have no toggle:

- routes declared on DTOs are only loaded when the `ostrel.dto_routes` resource is imported, and cost nothing otherwise;
- pagination and sorting only act on `#[GetList]` routes;
- the entity guard is always on, by design ([ADR 0009](0009-view-layer.md)).

### Dependencies between features

- **View disabled:** a route using `#[GetList]` or the `status` argument is a compile-time error, raised when the container is compiled, never during a request. Their behavior relies on the view layer, and ignoring them silently would change the responses.
- **OpenAPI without the view layer:** rejected by the configuration validation, with a message asking to disable `openapi` too. Without the view layer, the document cannot describe the responses.
- **Errors disabled:** the OpenAPI document keeps the error statuses of each operation with their description only, without the `Problem` schema, since the error format is then the one of Symfony or of the application.

### Flex recipe

The recipe:

- registers `Ostrel\OstrelBundle` for all environments;
- creates `config/packages/ostrel.yaml`, with the three toggles written explicitly and every other option listed with its default value, commented out. A commented default follows the bundle when the default changes in a later version; an explicit one would freeze it in the application;
- creates `config/routes/ostrel.yaml`, importing the `ostrel.dto_routes` resource.

Because of the license, the recipe is published in a recipe repository of the Ostrel organization, in the format Flex expects from custom repositories (an `index.json` and compiled recipes). Applications declare it once:

```json
{
    "extra": {
        "symfony": {
            "endpoint": [
                "https://api.github.com/repos/Ostrel-php/recipes/contents/index.json",
                "flex://defaults"
            ]
        }
    }
}
```

Declaring the endpoint is the opt-in: the index marks the recipe as not contributed (`is_contrib: false`), so that Flex applies it without the extra `allow-contrib` setting.

Flex picks the recipe from the version of the package. The `main` branch is aliased to `0.1.x-dev` (`branch-alias`), so that a development install gets the `0.1` recipe instead of an auto-generated one.

The README documents this step and, for applications without Flex, the manual equivalent. The recipe sources are kept in the `recipe/` directory of the Ostrel repository, next to the code whose configuration they describe, and tested against the configuration of the bundle. `make recipe` compiles them, and the result is published to the recipe repository on each release.

Moving the recipe to the contributed repository would require changing the license, which is outside the scope of this decision.

## Consequences

- An application keeps only the features it uses, configured the Symfony way.
- Inconsistent combinations fail at compile time or in the configuration, not in production.
- Installing Ostrel with Flex creates a documented configuration, once the endpoint is declared; this extra step is the price of the MPL-2.0 license.
- The recipe must be updated when an option is added or a default changes.

[flex]: https://symfony.com/doc/current/setup/flex.html
[recipes-contrib]: https://github.com/symfony/recipes-contrib
[flex-private]: https://symfony.com/doc/current/setup/flex_private_recipes.html
