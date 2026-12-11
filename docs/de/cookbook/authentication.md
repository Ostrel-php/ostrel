---
title: Authentifizierung
description: Die Routen einer Ostrel-API mit Symfony Security schützen und 401 und 403 als Probleme beantworten.
source_blob: 4edcf0933897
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

Ein fehlender oder ungültiger Token wird vom Authenticator selbst beantwortet, als reiner Text: Symfony erstellt diese Antwort, ohne eine Exception zu werfen, daher sieht Ostrel sie nie. Um ein Problem zu erhalten, wirf eine Exception aus dem Entry Point der Firewall und aus dem Failure Handler des Authenticators:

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

- `#[Problem]` sendet die Meldung als `detail` (siehe [Vertraulich gehaltene Meldungen](../guides/errors.md#vertraulich-gehaltene-meldungen)). Sein `status` teilt OpenAPI den Status mit, ohne die Exception zu erzeugen.
- Das erste Argument von `UnauthorizedHttpException` ist der Header `WWW-Authenticate`, der in der Problem-Antwort erhalten bleibt.
- Übergib die `AuthenticationException` nicht als vorherige Exception: Symfony würde sie in der Kette finden und die Authentifizierung erneut starten, mit der Meldung des Entry Points.

## OpenAPI

Ostrel liest `#[IsGranted]` nicht. Liste die Probleme der geschützten Routen mit [`#[ApiDoc]`](../reference/attributes.md#apidoc) auf und deklariere das Security Scheme mit einem [Prozessor](../guides/openapi.md#prozessoren):

```php
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

#[Route('/books')]
#[IsGranted('ROLE_USER')]
#[ApiDoc(problems: [Unauthorized::class, AccessDeniedHttpException::class])]
final class BookController
```

Bei einer auf einem DTO deklarierten Route steht `#[ApiDoc]` auf dem DTO.

[symfony-security]: https://symfony.com/doc/current/security.html
