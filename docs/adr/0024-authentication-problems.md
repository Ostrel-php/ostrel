# ADR 0024: Authentication errors as problems

- **Status:** Accepted
- **Date:** 2026-12-11

## Context

Every error of an Ostrel API is a problem ([ADR 0010](0010-error-handling.md)). With Symfony Security, a `403` is: `#[IsGranted]` throws an exception, which reaches the error handling of Ostrel. A `401` is not:

- a missing token reaches the entry point of the firewall, which returns a response;
- an invalid token reaches the failure handler of the authenticator, which returns a response.

Both are built by Symfony without an exception, in plain text: Ostrel never sees them. The [authentication cookbook](../cookbook/authentication.md) showed the workaround, the same class in every application.

Measured on Symfony 8.2: an exception thrown by the entry point or by the failure handler reaches `kernel.exception`. The `ExceptionListener` of Symfony Security looks for an `AuthenticationException` in the chain of previous exceptions: when it finds one, it starts the authentication again.

## Decision

- Ostrel provides `Ostrel\Security\UnauthorizedHandler`, both an entry point and a failure handler. It throws `Ostrel\Security\UnauthorizedException`, a `#[Problem(status: 401)]` subclass of `UnauthorizedHttpException`, without previous exception.
- The `detail` is "Authentication is required to access this resource." for a missing token, and the message key of the `AuthenticationException` for a failure, such as "Invalid credentials.". Symfony already replaces the messages that would reveal whether a user exists.
- The `WWW-Authenticate` header is the challenge given to the handler, `Bearer` by default.
- The handler is registered as `ostrel.security.unauthorized_handler`, with its class as alias, when `symfony/security-http` is installed. It is an optional integration, constrained by `conflict`.
- Nothing is applied implicitly: the application sets it in its firewall.

```yaml
security:
    firewalls:
        api:
            stateless: true
            entry_point: ostrel.security.unauthorized_handler
            access_token:
                token_handler: App\Security\AccessTokenHandler
                failure_handler: ostrel.security.unauthorized_handler
```

## Consequences

- `401` and `403` are problems, in the negotiated format, with a correlation identifier.
- `UnauthorizedException` can be listed in `#[ApiDoc(problems: [...])]`: its status is declared.
- Another challenge, such as `Basic realm="API"`, needs a service of the application built from the same class.
- `UnauthorizedHandler` and `UnauthorizedException` join the public API ([ADR 0021](0021-public-api-and-compatibility.md)).
