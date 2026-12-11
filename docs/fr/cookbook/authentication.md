---
title: Authentification
description: Protéger les routes d'une API Ostrel avec Symfony Security, et répondre aux 401 et 403 par des problèmes.
source_blob: 84b3e9e59be9
---

Ostrel ne gère pas la sécurité : [Symfony Security][symfony-security] s'en charge. Cette page met en place une API authentifiée par un bearer token, avec des erreurs renvoyées comme des problèmes.

```bash
composer require symfony/security-bundle
```

## Un authenticator par token

Une API est sans état : chaque requête porte son token dans l'en-tête `Authorization: Bearer ...`. L'authenticator `access_token` de Symfony le lit, et un handler de votre application retrouve l'utilisateur auquel il appartient :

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

`stateless: true` garde l'utilisateur hors de la session : rien ne survit à la requête, comme l'exige le [mode worker](../tools/runtimes.md).

## Protéger les routes

`#[IsGranted]` fonctionne sur les routes Ostrel comme sur n'importe quel controller, sur la classe ou sur une méthode :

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

Sur une [route déclarée sur un DTO](../guides/dto-routes.md), placez-le sur le handler : le handler est le controller de la route.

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

Un utilisateur qui n'a pas le rôle reçoit un problème `403`, sans rien à configurer :

```json
{
    "type": "about:blank",
    "title": "Forbidden",
    "status": 403,
    "detail": "Forbidden",
    "instance": "urn:uuid:6ae14b3f-b98c-4aa8-85c4-b72d6b187892"
}
```

## Répondre aux 401 par un problème

Un token absent ou invalide reçoit sa réponse de Symfony Security lui-même, en texte brut : le point d'entrée du firewall et le failure handler de l'authenticator construisent leur réponse sans lever d'exception, et la gestion des erreurs ne la voit donc jamais. Ostrel fournit un handler pour les deux, enregistré sous le nom `ostrel.security.unauthorized_handler` :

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

- Sans token, `detail` vaut "Authentication is required to access this resource.". Avec un token invalide, c'est le message de Symfony Security, qui n'indique jamais si l'utilisateur existe.
- Le problème suit le format négocié, et reçoit un identifiant de corrélation, comme n'importe quel autre.
- L'en-tête `WWW-Authenticate` vaut `Bearer`. Pour un autre schéma, déclarez un service de la même classe avec votre challenge, et utilisez-le à la place :

```yaml
# config/services.yaml
services:
    app.unauthorized_handler:
        class: Ostrel\Security\UnauthorizedHandler
        arguments: ['Basic realm="API"']
```

La conception est décrite dans l'[ADR 0024](../../adr/0024-authentication-problems.md).

## OpenAPI

Ostrel ne lit pas `#[IsGranted]`. Listez les problèmes des routes protégées avec [`#[ApiDoc]`](../reference/attributes.md#apidoc), et déclarez le schéma de sécurité avec un [processor](../guides/openapi.md#processors) :

```php
use Ostrel\Security\UnauthorizedException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

#[Route('/books')]
#[IsGranted('ROLE_USER')]
#[ApiDoc(problems: [UnauthorizedException::class, AccessDeniedHttpException::class])]
final class BookController
```

Sur une route déclarée sur un DTO, `#[ApiDoc]` se place sur le DTO.

[symfony-security]: https://symfony.com/doc/current/security.html
