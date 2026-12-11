---
title: Autenticación
description: Protege las rutas de una API Ostrel con Symfony Security, y responde a los 401 y 403 como problemas.
source_blob: 84b3e9e59be9
---

Ostrel no gestiona la seguridad: de eso se encarga [Symfony Security][symfony-security]. Esta página configura una API autenticada con un bearer token, cuyos errores se responden como problemas.

```bash
composer require symfony/security-bundle
```

## Un autenticador de tokens

Una API no tiene estado: cada petición lleva su token en la cabecera `Authorization: Bearer ...`. El autenticador `access_token` de Symfony lo lee, y un handler tuyo encuentra el usuario al que pertenece:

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

`stateless: true` mantiene al usuario fuera de la sesión: nada sobrevive a la petición, como exige el [modo worker](../tools/runtimes.md).

## Proteger las rutas

`#[IsGranted]` funciona en las rutas de Ostrel como en cualquier controlador, en la clase o en un método:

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

En una [ruta declarada en un DTO](../guides/dto-routes.md), colócalo en el handler: el handler es el controlador de la ruta.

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

Un usuario sin el rol recibe un problema `403`, sin nada que configurar:

```json
{
    "type": "about:blank",
    "title": "Forbidden",
    "status": 403,
    "detail": "Forbidden",
    "instance": "urn:uuid:6ae14b3f-b98c-4aa8-85c4-b72d6b187892"
}
```

## Responder a los 401 como problemas

A un token ausente o no válido responde el propio Symfony Security, en texto plano: el punto de entrada (entry point) del firewall y el failure handler del autenticador construyen su respuesta sin lanzar ninguna excepción, así que la gestión de errores nunca la ve. Ostrel proporciona un handler para ambos, registrado como `ostrel.security.unauthorized_handler`:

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

- Sin token, `detail` es "Authentication is required to access this resource.". Con un token no válido, es el mensaje de Symfony Security, que nunca revela si el usuario existe.
- El problema sigue el formato negociado, y recibe un identificador de correlación, como cualquier otro.
- La cabecera `WWW-Authenticate` es `Bearer`. Para otro esquema, declara un servicio de la misma clase con tu challenge, y úsalo en su lugar:

```yaml
# config/services.yaml
services:
    app.unauthorized_handler:
        class: Ostrel\Security\UnauthorizedHandler
        arguments: ['Basic realm="API"']
```

El diseño se describe en el [ADR 0024](../../adr/0024-authentication-problems.md).

## OpenAPI

Ostrel no lee `#[IsGranted]`. Lista los problemas de las rutas protegidas con [`#[ApiDoc]`](../reference/attributes.md#apidoc), y declara el esquema de seguridad con un [procesador](../guides/openapi.md#procesadores):

```php
use Ostrel\Security\UnauthorizedException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

#[Route('/books')]
#[IsGranted('ROLE_USER')]
#[ApiDoc(problems: [UnauthorizedException::class, AccessDeniedHttpException::class])]
final class BookController
```

En una ruta declarada en un DTO, `#[ApiDoc]` va en el DTO.

[symfony-security]: https://symfony.com/doc/current/security.html
