---
title: Autenticación
description: Protege las rutas de una API Ostrel con Symfony Security, y responde a los 401 y 403 como problemas.
source_blob: 4edcf0933897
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

A un token ausente o no válido responde el propio autenticador, en texto plano: Symfony construye esta respuesta sin lanzar ninguna excepción, así que Ostrel nunca la ve. Para obtener un problema, lanza una excepción desde el punto de entrada (entry point) del firewall y desde el failure handler del autenticador:

```php
namespace App\Security;

use Ostrel\Attribute\Problem;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

#[Problem(status: 401)]
final class Unauthorized extends UnauthorizedHttpException
{
}
```

```php
namespace App\Security;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authentication\AuthenticationFailureHandlerInterface;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

final readonly class UnauthorizedHandler implements AuthenticationEntryPointInterface, AuthenticationFailureHandlerInterface
{
    // No token
    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        throw new Unauthorized('Bearer', 'An access token is required.');
    }

    // Invalid token
    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        throw new Unauthorized('Bearer error="invalid_token"', 'The access token is invalid.');
    }
}
```

```yaml
# config/packages/security.yaml
security:
    firewalls:
        api:
            stateless: true
            provider: users
            entry_point: App\Security\UnauthorizedHandler
            access_token:
                token_handler: App\Security\AccessTokenHandler
                failure_handler: App\Security\UnauthorizedHandler
```

```http
HTTP/1.1 401 Unauthorized
Content-Type: application/problem+json
WWW-Authenticate: Bearer error="invalid_token"

{
    "type": "about:blank",
    "title": "Unauthorized",
    "status": 401,
    "detail": "The access token is invalid.",
    "instance": "urn:uuid:2c8e95be-2e9e-4548-adeb-f9a05284a449"
}
```

- `#[Problem]` envía el mensaje como `detail` (consulta [Mensajes que se mantienen privados](../guides/errors.md#mensajes-que-se-mantienen-privados)). Su `status` permite a OpenAPI conocer el estado sin construir la excepción.
- El primer argumento de `UnauthorizedHttpException` es la cabecera `WWW-Authenticate`, que se conserva en la respuesta de problema.
- No pases la `AuthenticationException` como excepción anterior: Symfony la encontraría en la cadena y volvería a iniciar la autenticación, con el mensaje del punto de entrada.

## OpenAPI

Ostrel no lee `#[IsGranted]`. Lista los problemas de las rutas protegidas con [`#[ApiDoc]`](../reference/attributes.md#apidoc), y declara el esquema de seguridad con un [procesador](../guides/openapi.md#procesadores):

```php
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

#[Route('/books')]
#[IsGranted('ROLE_USER')]
#[ApiDoc(problems: [Unauthorized::class, AccessDeniedHttpException::class])]
final class BookController
```

En una ruta declarada en un DTO, `#[ApiDoc]` va en el DTO.

[symfony-security]: https://symfony.com/doc/current/security.html
