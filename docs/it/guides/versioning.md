---
title: Versioni dell'API
description: Servire più versioni di un'API, ciascuna con il proprio documento OpenAPI, e deprecare quelle vecchie.
source_blob: f6f469dd1ac0
---

Una modifica che rompe la compatibilità richiede una nuova versione dell'API, servita accanto alla precedente finché i suoi client non migrano. `#[ApiVersion]` inserisce delle rotte in una versione: il loro percorso riceve il prefisso della versione, e ogni versione riceve il proprio documento OpenAPI.

Il versionamento è attivo solo dove l'attributo è presente. Un'API che non lo usa mantiene i suoi percorsi e il suo documento, e non riceve alcun header.

## Versionare le rotte

```php
use Ostrel\Attribute\ApiVersion;

#[Route('/books')]
#[ApiVersion('2')]
final class BookController
{
    #[Get('/{id:book}')]      // GET /v2/books/{id}
    public function show(Book $book): BookView
    {
        // ...
    }
}
```

- `#[ApiVersion]` si applica a una classe controller, a un metodo di un controller o a un [DTO che dichiara rotte](dto-routes.md). Su un metodo, ha la precedenza sulla classe.
- Il prefisso `/v{version}` precede l'intero percorso, compreso il prefisso della classe.
- Una versione è composta da lettere, cifre, `.`, `_` e `-`: `2`, `2.1` o `2026-12`.
- Anche le rotte della classe dichiarate con un `#[Route]` di Symfony vengono versionate.
- Le rotte senza l'attributo non hanno versione, come `/health`: appartengono a tutte le versioni.

Di solito più versioni vivono in più controller, così che ciascuna evolva da sola:

```php
#[Route('/books')]
#[ApiVersion('1')]
final class BookV1Controller
{
    // GET /v1/books/{id}
}

#[Route('/books')]
#[ApiVersion('2')]
final class BookV2Controller
{
    // GET /v2/books/{id}
}
```

Una rotta che non cambia tra le versioni le dichiara tutte:

```php
#[Get('/authors', name: 'authors')]
#[ApiVersion('1', '2')]
public function authors(): array
```

Viene allora registrata una volta per versione, come `/v1/authors` e `/v2/authors`.

Il nome di una rotta versionata riceve il suffisso della sua versione: `authors_v1` e `authors_v2`, `books_show_v2`, o `genres_v2.fr` per una rotta localizzata. Due controller di due versioni possono così dare lo stesso nome a una rotta senza sostituirsi a vicenda. Genera i loro URL con il nome con suffisso; anche gli alias ricevono il suffisso.

Il prefisso si imposta con `ostrel.versioning.prefix`. Deve iniziare con `/` e contenere `{version}`:

```yaml
# config/packages/ostrel.yaml
ostrel:
    versioning:
        prefix: /api/v{version}
```

## Un documento OpenAPI per versione

Ogni versione ha il proprio documento [OpenAPI](openapi.md), con le rotte della versione e le rotte senza versione. Il documento servito della versione `2` si trova sotto il prefisso della versione:

| Percorso | Documento |
|---|---|
| `/openapi.json` | Le rotte senza versione |
| `/v1/openapi.json` | Versione 1 |
| `/v2/openapi.json` | Versione 2 |

```bash
php bin/console ostrel:openapi:dump --api-version=2
```

Confrontare in CI i documenti di due versioni mostra cosa è cambiato tra l'una e l'altra.

## Deprecare una versione

Una versione viene deprecata nella configurazione, una volta per tutte le sue rotte:

```yaml
# config/packages/ostrel.yaml
ostrel:
    versioning:
        deprecated:
            '1':
                since: '2026-12-01'
                sunset: '2027-06-30'
                link: 'https://example.com/migrate-to-v2'
```

Ogni risposta di una rotta della versione 1, errori compresi, lo comunica allora al client:

```http
HTTP/1.1 200 OK
Deprecation: @1796083200
Sunset: Wed, 30 Jun 2027 00:00:00 GMT
Link: <https://example.com/migrate-to-v2>; rel="deprecation"
```

- `Deprecation` ([RFC 9745][rfc9745]) indica la data della deprecazione, come `@` seguito da un timestamp Unix. `since` è obbligatorio.
- `Sunset` ([RFC 8594][rfc8594]) indica la data dopo la quale la versione potrebbe smettere di rispondere. È facoltativo, come `link`.
- Le operazioni della versione sono contrassegnate come `deprecated` nel suo documento OpenAPI.

Metti le versioni tra virgolette in YAML: senza virgolette, `2.1` verrebbe letto come un numero. Le date sono fisse, come `YYYY-MM-DD` o RFC 3339 (`2026-12-01T00:00:00+00:00`), e vengono verificate quando la configurazione viene caricata: una data relativa come `now` viene rifiutata.

La progettazione è descritta nell'[ADR 0023](../../adr/0023-api-versioning.md).

[rfc9745]: https://www.rfc-editor.org/rfc/rfc9745
[rfc8594]: https://www.rfc-editor.org/rfc/rfc8594
