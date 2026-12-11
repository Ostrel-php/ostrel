---
title: Authentifizierung
description: Die Routen einer Ostrel-API mit Symfony Security schützen und 401 und 403 als Probleme beantworten.
source_blob: 84b3e9e59be9
---

Ostrel kümmert sich nicht um Sicherheit: Das übernimmt [Symfony Security][symfony-security]. Diese Seite richtet eine API ein, die über einen Bearer-Token authentifiziert wird und deren Fehler als Probleme beantwortet werden.

```bash
composer require symfony/security-bundle
```

## Ein Token-Authenticator

Eine API ist zustandslos: Jede Anfrage trägt ihren Token im Header `Authorization: Bearer ...`. Der Authenticator `access_token` von Symfony liest ihn, und ein eigener Handler findet den Benutzer, dem er gehört:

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

`stateless: true` hält den Benutzer aus der Session heraus: Nichts überdauert die Anfrage, wie es der [Worker-Modus](../tools/runtimes.md) verlangt.

## Die Routen schützen

`#[IsGranted]` funktioniert auf Ostrel-Routen wie auf jedem Controller, auf der Klasse oder auf einer Methode:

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

Bei einer [auf einem DTO deklarierten Route](../guides/dto-routes.md) steht es auf dem Handler: Der Handler ist der Controller der Route.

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

Ein Benutzer ohne die Rolle erhält ein `403`-Problem, ohne dass etwas konfiguriert werden muss:

```json
{
    "type": "about:blank",
    "title": "Forbidden",
    "status": 403,
    "detail": "Forbidden",
    "instance": "urn:uuid:6ae14b3f-b98c-4aa8-85c4-b72d6b187892"
}
```

## 401 als Problem beantworten

Ein fehlender oder ungültiger Token wird von Symfony Security selbst beantwortet, als reiner Text: Der Entry Point der Firewall und der Failure Handler des Authenticators erstellen ihre Antwort, ohne eine Exception zu werfen, daher sieht die Fehlerbehandlung sie nie. Ostrel stellt für beide einen Handler bereit, registriert als `ostrel.security.unauthorized_handler`:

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

- Ohne Token ist `detail` "Authentication is required to access this resource.". Bei einem ungültigen Token ist es die Meldung von Symfony Security, die nie verrät, ob der Benutzer existiert.
- Das Problem folgt dem ausgehandelten Format und erhält einen Korrelationsbezeichner, wie jedes andere.
- Der Header `WWW-Authenticate` ist `Bearer`. Für ein anderes Schema deklariere einen Service derselben Klasse mit deiner Challenge und verwende ihn stattdessen:

```yaml
# config/services.yaml
services:
    app.unauthorized_handler:
        class: Ostrel\Security\UnauthorizedHandler
        arguments: ['Basic realm="API"']
```

Das Design ist in [ADR 0024](../../adr/0024-authentication-problems.md) beschrieben.

## OpenAPI

Ostrel liest `#[IsGranted]` nicht. Liste die Probleme der geschützten Routen mit [`#[ApiDoc]`](../reference/attributes.md#apidoc) auf und deklariere das Security Scheme mit einem [Prozessor](../guides/openapi.md#prozessoren):

```php
use Ostrel\Security\UnauthorizedException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

#[Route('/books')]
#[IsGranted('ROLE_USER')]
#[ApiDoc(problems: [UnauthorizedException::class, AccessDeniedHttpException::class])]
final class BookController
```

Bei einer auf einem DTO deklarierten Route steht `#[ApiDoc]` auf dem DTO.

[symfony-security]: https://symfony.com/doc/current/security.html
