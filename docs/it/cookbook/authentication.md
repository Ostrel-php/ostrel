---
title: Autenticazione
description: Proteggere le rotte di un'API Ostrel con Symfony Security, e rispondere ai 401 e 403 con problemi.
source_blob: 4edcf0933897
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

A un token mancante o non valido risponde l'authenticator stesso, in testo semplice: Symfony costruisce questa risposta senza lanciare un'eccezione, quindi Ostrel non la vede mai. Per ottenere un problema, lancia un'eccezione dall'entry point del firewall e dal failure handler dell'authenticator:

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

- `#[Problem]` invia il messaggio come `detail` (vedi [Messaggi mantenuti privati](../guides/errors.md#messaggi-mantenuti-privati)). Il suo `status` permette a OpenAPI di conoscere lo stato senza costruire l'eccezione.
- Il primo argomento di `UnauthorizedHttpException` è l'header `WWW-Authenticate`, mantenuto nella risposta del problema.
- Non passare l'`AuthenticationException` come eccezione precedente: Symfony la troverebbe nella catena e avvierebbe di nuovo l'autenticazione, con il messaggio dell'entry point.

## OpenAPI

Ostrel non legge `#[IsGranted]`. Elenca i problemi delle rotte protette con [`#[ApiDoc]`](../reference/attributes.md#apidoc), e dichiara lo schema di sicurezza con un [processor](../guides/openapi.md#processor):

```php
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

#[Route('/books')]
#[IsGranted('ROLE_USER')]
#[ApiDoc(problems: [Unauthorized::class, AccessDeniedHttpException::class])]
final class BookController
```

Su una rotta dichiarata su un DTO, `#[ApiDoc]` va sul DTO.

[symfony-security]: https://symfony.com/doc/current/security.html
