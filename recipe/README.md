# Ostrel Flex recipe

Sources of the [Symfony Flex](https://symfony.com/doc/current/setup/flex.html) recipe of Ostrel ([ADR 0015](../docs/adr/0015-feature-toggles-and-flex-recipe.md)), in the layout of a recipe repository: `<vendor>/<package>/<minimum version>/`.

The recipe:

- registers `Ostrel\OstrelBundle` for all environments;
- creates `config/packages/ostrel.yaml`, with the feature toggles written explicitly and the other options commented out with their default value;
- creates `config/routes/ostrel.yaml`, importing the routes declared on DTOs.

Ostrel is under MPL-2.0, which the contributed recipes repository does not accept. The recipe is published, compiled, in the [Ostrel-php/recipes](https://github.com/Ostrel-php/recipes) repository, which applications declare once in their `composer.json`:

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

Update the recipe when an option is added or a default changes, then publish it again. A new recipe version directory is only needed when a change does not apply to the versions already covered.
