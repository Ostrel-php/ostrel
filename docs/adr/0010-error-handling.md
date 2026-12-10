# ADR 0010: Error handling with RFC 9457 Problem Details

- **Status:** Accepted
- **Date:** 2026-12-09

## Context

API clients need machine-readable errors. [RFC 9457][rfc9457] (Problem Details for HTTP APIs) defines them: a document with the members `type`, `title`, `status`, `detail` and `instance`, plus extension members, served as `application/problem+json` or `application/problem+xml`.

With the Serializer component installed, Symfony 8.2 already renders errors through `SerializerErrorRenderer` and `ProblemNormalizer`, maps exceptions to status codes (`#[WithHttpStatus]`, `framework.exceptions`) and normalizes validation errors as a `violations` list. Measured on the sandbox, it falls short of the RFC and of the Ostrel view layer ([ADR 0009](0009-view-layer.md)):

- the default `type` is an obsolete RFC 2616 link and the default `title` is "An error occurred";
- XML errors are served as `text/xml` with a `<response>` root;
- requests matching no route (404, 405) and the 406 of the view layer get the HTML debug page, because the request format falls back to HTML;
- `Vary: Accept` is sent twice.

## Decision

Ostrel keeps the Symfony mechanisms (status mapping, logging, validation errors) and renders every error as an RFC 9457 problem.

### Scope

- By default, every request gets problem responses: an Ostrel application is an API.
- `ostrel.errors.paths` restricts them to the requests whose path matches one of the given regular expressions (`['^/api/']`). The path is used rather than the route name, since 404 and 405 errors have no route. Other requests keep the Symfony error rendering.

### Format

- The format is the one negotiated by the view layer for Ostrel routes. For other requests in scope (404, 405...), it is negotiated from the `Accept` header the same way; when no enabled format is acceptable (406), JSON is used.
- JSON errors are served as `application/problem+json`; XML errors as `application/problem+xml`, with a `<problem xmlns="urn:ietf:rfc:7807">` root as defined in RFC 9457, Appendix B.
- `Vary: Accept` is sent once.

### Members

| Member | Value |
|---|---|
| `type` | `type` of `#[Problem]`, the validation type of Symfony for validation errors, `about:blank` otherwise |
| `title` | `title` of `#[Problem]`, otherwise the reason phrase of the status code (as the RFC requires with `about:blank`) |
| `status` | the status code of the response |
| `detail` | the exception message when it is meant for clients (see below), otherwise the reason phrase |
| `instance` | see below |

In debug mode, Symfony adds the exception class and trace; this is kept.

### Problem types

Application exceptions declare their problem type with an Ostrel attribute:

```php
#[Problem(type: 'https://api.example.com/problems/out-of-stock', title: 'Out of stock', status: 409)]
final class OutOfStock extends \DomainException
{
    public function __construct(
        public readonly string $sku,
        public readonly ?string $instance = null,
    ) {
        parent::__construct(\sprintf('Product %s is out of stock.', $sku));
    }
}
```

- `status` converts the exception to an HTTP exception, like `#[WithHttpStatus]`; `framework.exceptions` keeps precedence.
- The public properties of the exception become extension members (`"sku": "..."`), except `instance`.
- The attribute is inherited by subclasses.

### Exposure of the detail

Exception messages may contain internal information (class names, identifiers). The message is exposed as `detail` only when it is meant for clients: exceptions carrying `#[Problem]`, including the exceptions thrown by Ostrel itself (such as the 406 of the view layer), and validation errors. Other exceptions get the reason phrase, unless debug mode is on.

### Instance

1. A public `instance` property of the exception, when set, is used as is.
2. Otherwise Ostrel generates a correlation identifier, `urn:uuid:<UUID v4>`, so that a client can report an error that support finds in the logs. With Monolog, a processor adds it as `problem_instance` to the log record of the exception. Without Monolog, it is only in the response.
3. `ostrel.errors.instance: none` disables the generated identifier.

### Validation

`symfony/validator` becomes a requirement, so that the constraints declared on DTOs are enforced by `#[MapRequestPayload]` and `#[MapQueryString]`. The `violations` member of Symfony is kept as is.

### Integration

- The Ostrel error renderer decorates the `error_renderer` service; out of scope requests go to the decorated renderer.
- A normalizer completes the result of the Symfony `ProblemNormalizer` (type, title, detail, extensions, instance).
- A `kernel.exception` listener, before the Symfony logging (priority 0), applies the `status` of `#[Problem]`.
- The correlation identifiers are kept per exception object in a `WeakMap`, reset between requests in worker mode.

## Consequences

- Every error of an Ostrel API follows RFC 9457, in JSON or XML, including routing errors.
- Business errors are declared next to the exception, with no mapping configuration.
- Log correlation requires Monolog.

[rfc9457]: https://www.rfc-editor.org/rfc/rfc9457
