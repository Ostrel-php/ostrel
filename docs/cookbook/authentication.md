---
title: Authentication
description: Protect the routes of an Ostrel API with Symfony Security, and answer 401 and 403 as problems.
---

Ostrel does not handle security: [Symfony Security][symfony-security] does. This page sets up an API authenticated by a bearer token, with the errors answered as problems.

```bash
composer require symfony/security-bundle
```

## A token authenticator

An API is stateless: each request carries its token in the `Authorization: Bearer ...` header. The `access_token` authenticator of Symfony reads it, and a handler of yours finds the user it belongs to:

```php
namespace App\Security;

use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

final readonly class AccessTokenHandler implements AccessTokenHandlerInterface
{
    public function __construct(private ApiTokenRepository $tokens)
    {
    }

    public function getUserBadgeFrom(#[\SensitiveParameter] string $accessToken): UserBadge
    {
        $token = $this->tokens->findValid($accessToken) ?? throw new BadCredentialsException('Invalid access token.');

        return new UserBadge($token->userIdentifier);
    }
}
```

```yaml
# config/packages/security.yaml
security:
    providers:
        users:
            entity: { class: App\Entity\User, property: email }

    role_hierarchy:
        ROLE_ADMIN: ROLE_USER

    firewalls:
        api:
            stateless: true
            provider: users
            access_token:
                token_handler: App\Security\AccessTokenHandler
```

`stateless: true` keeps the user out of the session: nothing survives the request, as [worker mode](../tools/runtimes.md) requires.

## Protecting the routes

`#[IsGranted]` works on Ostrel routes as on any controller, on the class or on a method:

```php
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/books')]
#[IsGranted('ROLE_USER')]
final class BookController
{
    #[Get('/{id:book}')]
    public function show(Book $book, #[CurrentUser] User $user): BookView
    {
        // ...
    }

    #[Delete('/{id:book}')]
    #[IsGranted('ROLE_ADMIN')]
    public function delete(Book $book): void
    {
        // ...
    }
}
```

On a [route declared on a DTO](../guides/dto-routes.md), put it on the handler: the handler is the controller of the route.

```php
#[IsGranted('ROLE_ADMIN')]
final readonly class CreateBookHandler
{
    public function __invoke(#[MapRequestPayload] CreateBook $input): BookView
    {
        // ...
    }
}
```

A user without the role gets a `403` problem, with nothing to configure:

```json
{
    "type": "about:blank",
    "title": "Forbidden",
    "status": 403,
    "detail": "Forbidden",
    "instance": "urn:uuid:6ae14b3f-b98c-4aa8-85c4-b72d6b187892"
}
```

## Answering 401 as a problem

A missing or invalid token is answered by Symfony Security itself, in plain text: the entry point of the firewall and the failure handler of the authenticator build their response without throwing an exception, so the error handling never sees it. Ostrel provides a handler for both, registered as `ostrel.security.unauthorized_handler`:

```yaml
# config/packages/security.yaml
security:
    firewalls:
        api:
            stateless: true
            provider: users
            entry_point: ostrel.security.unauthorized_handler
            access_token:
                token_handler: App\Security\AccessTokenHandler
                failure_handler: ostrel.security.unauthorized_handler
```

```http
HTTP/1.1 401 Unauthorized
Content-Type: application/problem+json
WWW-Authenticate: Bearer

{
    "type": "about:blank",
    "title": "Unauthorized",
    "status": 401,
    "detail": "Invalid credentials.",
    "instance": "urn:uuid:2c8e95be-2e9e-4548-adeb-f9a05284a449"
}
```

- Without a token, `detail` is "Authentication is required to access this resource.". With an invalid one, it is the message of Symfony Security, which never tells whether the user exists.
- The problem follows the negotiated format, and gets a correlation identifier, like any other.
- The `WWW-Authenticate` header is `Bearer`. For another scheme, declare a service of the same class with your challenge, and use it instead:

```yaml
# config/services.yaml
services:
    app.unauthorized_handler:
        class: Ostrel\Security\UnauthorizedHandler
        arguments: ['Basic realm="API"']
```

The design is described in [ADR 0024](../adr/0024-authentication-problems.md).

## OpenAPI

Ostrel does not read `#[IsGranted]`. List the problems of the protected routes with [`#[ApiDoc]`](../reference/attributes.md#apidoc), and declare the security scheme with a [processor](../guides/openapi.md#processors):

```php
use Ostrel\Security\UnauthorizedException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

#[Route('/books')]
#[IsGranted('ROLE_USER')]
#[ApiDoc(problems: [UnauthorizedException::class, AccessDeniedHttpException::class])]
final class BookController
```

On a route declared on a DTO, `#[ApiDoc]` goes on the DTO.

[symfony-security]: https://symfony.com/doc/current/security.html
