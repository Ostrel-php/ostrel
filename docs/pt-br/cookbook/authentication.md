---
title: Autenticação
description: Proteja as rotas de uma API Ostrel com o Symfony Security, e responda 401 e 403 como problemas.
source_blob: 84b3e9e59be9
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

Um token ausente ou inválido é respondido pelo próprio Symfony Security, em texto puro: o entry point do firewall e o failure handler do autenticador constroem a sua resposta sem lançar uma exceção, então o tratamento de erros nunca a vê. O Ostrel fornece um handler para os dois, registrado como `ostrel.security.unauthorized_handler`:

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

- Sem token, `detail` é "Authentication is required to access this resource.". Com um token inválido, é a mensagem do Symfony Security, que nunca revela se o usuário existe.
- O problema segue o formato negociado e recebe um identificador de correlação, como qualquer outro.
- O cabeçalho `WWW-Authenticate` é `Bearer`. Para outro esquema, declare um serviço da mesma classe com o seu desafio e use-o no lugar:

```yaml
# config/services.yaml
services:
    app.unauthorized_handler:
        class: Ostrel\Security\UnauthorizedHandler
        arguments: ['Basic realm="API"']
```

O design é descrito no [ADR 0024](../../adr/0024-authentication-problems.md).

## OpenAPI

O Ostrel não lê `#[IsGranted]`. Liste os problemas das rotas protegidas com [`#[ApiDoc]`](../reference/attributes.md#apidoc), e declare o esquema de segurança com um [processor](../guides/openapi.md#processors):

```php
use Ostrel\Security\UnauthorizedException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

#[Route('/books')]
#[IsGranted('ROLE_USER')]
#[ApiDoc(problems: [UnauthorizedException::class, AccessDeniedHttpException::class])]
final class BookController
```

Em uma rota declarada em um DTO, `#[ApiDoc]` vai no DTO.

[symfony-security]: https://symfony.com/doc/current/security.html
