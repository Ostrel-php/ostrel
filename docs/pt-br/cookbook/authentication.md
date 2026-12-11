---
title: Autenticação
description: Proteja as rotas de uma API Ostrel com o Symfony Security, e responda 401 e 403 como problemas.
source_blob: 4edcf0933897
---

O Ostrel não cuida da segurança: quem cuida é o [Symfony Security][symfony-security]. Esta página configura uma API autenticada por um bearer token, com os erros respondidos como problemas.

```bash
composer require symfony/security-bundle
```

## Um autenticador de token

Uma API é stateless: cada requisição carrega o seu token no cabeçalho `Authorization: Bearer ...`. O autenticador `access_token` do Symfony o lê, e um handler seu encontra o usuário a quem ele pertence:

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

`stateless: true` mantém o usuário fora da sessão: nada sobrevive à requisição, como o [modo worker](../tools/runtimes.md) exige.

## Protegendo as rotas

`#[IsGranted]` funciona nas rotas do Ostrel como em qualquer controller, na classe ou em um método:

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

Em uma [rota declarada em um DTO](../guides/dto-routes.md), coloque-o no handler: o handler é o controller da rota.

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

Um usuário sem a role recebe um problema `403`, sem nada a configurar:

```json
{
    "type": "about:blank",
    "title": "Forbidden",
    "status": 403,
    "detail": "Forbidden",
    "instance": "urn:uuid:6ae14b3f-b98c-4aa8-85c4-b72d6b187892"
}
```

## Respondendo 401 como um problema

Um token ausente ou inválido é respondido pelo próprio autenticador, em texto puro: o Symfony constrói essa resposta sem lançar uma exceção, então o Ostrel nunca a vê. Para obter um problema, lance uma exceção a partir do entry point do firewall e do failure handler do autenticador:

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

- `#[Problem]` envia a mensagem como `detail` (veja [Mensagens mantidas privadas](../guides/errors.md#mensagens-mantidas-privadas)). O seu `status` permite ao OpenAPI conhecer o status sem construir a exceção.
- O primeiro argumento de `UnauthorizedHttpException` é o cabeçalho `WWW-Authenticate`, mantido na resposta de problema.
- Não passe a `AuthenticationException` como exceção anterior: o Symfony a encontraria na cadeia e iniciaria a autenticação de novo, com a mensagem do entry point.

## OpenAPI

O Ostrel não lê `#[IsGranted]`. Liste os problemas das rotas protegidas com [`#[ApiDoc]`](../reference/attributes.md#apidoc), e declare o esquema de segurança com um [processor](../guides/openapi.md#processors):

```php
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

#[Route('/books')]
#[IsGranted('ROLE_USER')]
#[ApiDoc(problems: [Unauthorized::class, AccessDeniedHttpException::class])]
final class BookController
```

Em uma rota declarada em um DTO, `#[ApiDoc]` vai no DTO.

[symfony-security]: https://symfony.com/doc/current/security.html
