---
title: Autenticazione
description: Proteggere le rotte di un'API Ostrel con Symfony Security, e rispondere ai 401 e 403 con problemi.
source_blob: 84b3e9e59be9
---

Ostrel non gestisce la sicurezza: se ne occupa [Symfony Security][symfony-security]. Questa pagina configura un'API autenticata da un token bearer, con gli errori restituiti come problemi.

```bash
composer require symfony/security-bundle
```

## Un authenticator a token

Un'API è stateless: ogni richiesta porta il proprio token nell'header `Authorization: Bearer ...`. L'authenticator `access_token` di Symfony lo legge, e un tuo handler trova l'utente a cui appartiene:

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

`stateless: true` tiene l'utente fuori dalla sessione: nulla sopravvive alla richiesta, come richiede la [modalità worker](../tools/runtimes.md).

## Proteggere le rotte

`#[IsGranted]` funziona sulle rotte Ostrel come su qualsiasi controller, sulla classe o su un metodo:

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

Su una [rotta dichiarata su un DTO](../guides/dto-routes.md), mettilo sull'handler: l'handler è il controller della rotta.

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

Un utente senza il ruolo riceve un problema `403`, senza nulla da configurare:

```json
{
    "type": "about:blank",
    "title": "Forbidden",
    "status": 403,
    "detail": "Forbidden",
    "instance": "urn:uuid:6ae14b3f-b98c-4aa8-85c4-b72d6b187892"
}
```

## Rispondere ai 401 con un problema

A un token mancante o non valido risponde Symfony Security stesso, in testo semplice: l'entry point del firewall e il failure handler dell'authenticator costruiscono la loro risposta senza lanciare un'eccezione, quindi la gestione degli errori non la vede mai. Ostrel fornisce un handler per entrambi, registrato come `ostrel.security.unauthorized_handler`:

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

- Senza token, `detail` è "Authentication is required to access this resource.". Con un token non valido, è il messaggio di Symfony Security, che non rivela mai se l'utente esiste.
- Il problema segue il formato negoziato, e riceve un identificativo di correlazione, come qualsiasi altro.
- L'header `WWW-Authenticate` è `Bearer`. Per un altro schema, dichiara un servizio della stessa classe con la tua challenge, e usalo al suo posto:

```yaml
# config/services.yaml
services:
    app.unauthorized_handler:
        class: Ostrel\Security\UnauthorizedHandler
        arguments: ['Basic realm="API"']
```

La progettazione è descritta nell'[ADR 0024](../../adr/0024-authentication-problems.md).

## OpenAPI

Ostrel non legge `#[IsGranted]`. Elenca i problemi delle rotte protette con [`#[ApiDoc]`](../reference/attributes.md#apidoc), e dichiara lo schema di sicurezza con un [processor](../guides/openapi.md#processor):

```php
use Ostrel\Security\UnauthorizedException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

#[Route('/books')]
#[IsGranted('ROLE_USER')]
#[ApiDoc(problems: [UnauthorizedException::class, AccessDeniedHttpException::class])]
final class BookController
```

Su una rotta dichiarata su un DTO, `#[ApiDoc]` va sul DTO.

[symfony-security]: https://symfony.com/doc/current/security.html
