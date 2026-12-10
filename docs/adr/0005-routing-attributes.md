# ADR 0005: Routing attributes

- **Status:** Accepted
- **Date:** 2026-12-08

## Context

Symfony developers know the [`#[Route]` attribute][symfony-routing]. HTTP verb attributes (`#[Get]`, `#[Post]`) are more concise for API controllers.

## Decision

Ostrel supports both:

- The native Symfony `#[Route]` attribute, unchanged.
- Ostrel attributes `#[Get]`, `#[Post]`, `#[Put]`, `#[Patch]`, `#[Delete]` in the `Ostrel\Attribute` namespace.

Both can be mixed, including a class-level `#[Route]` prefix with method-level Ostrel attributes.

**Implementation:** Ostrel attributes extend `Symfony\Component\Routing\Attribute\Route` through an abstract `HttpMethodRoute` class that fixes the HTTP method. Its constructor mirrors the `Route` constructor without the `methods` parameter.

A proof of concept confirmed that Symfony 8.2 handles these subclasses without a custom loader:

- The attribute loader (`AttributeClassLoader`) reads route attributes with `\ReflectionAttribute::IS_INSTANCEOF`.
- Controller autoconfiguration (`routing.controllers` resource) resolves configurators through the attribute class hierarchy, so classes using only Ostrel attributes are tagged as controllers.

## Consequences

- No learning curve for Symfony developers.
- No routing code to maintain in Ostrel besides the attributes.
- A parameter added to the `Route` constructor by a Symfony release must be added to `HttpMethodRoute`. A test compares both constructors and fails when they diverge.

[symfony-routing]: https://symfony.com/doc/current/routing.html
