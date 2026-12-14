---
title: Versões da API
description: Sirva várias versões de uma API, cada uma com o seu documento OpenAPI, e torne as antigas obsoletas.
source_blob: f6f469dd1ac0
---

Uma mudança que quebra a compatibilidade precisa de uma nova versão da API, servida ao lado da anterior até que os seus clientes migrem. `#[ApiVersion]` coloca rotas em uma versão: o caminho delas recebe o prefixo da versão, e cada versão recebe o seu próprio documento OpenAPI.

O versionamento só é ativado onde o atributo é encontrado. Uma API sem ele mantém os seus caminhos e o seu documento, e não recebe nenhum cabeçalho.

## Versionando as rotas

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

- `#[ApiVersion]` vai em uma classe de controller, em um método de controller ou em um [DTO que declara rotas](dto-routes.md). Em um método, ele tem precedência sobre a classe.
- O prefixo `/v{version}` vem antes do caminho inteiro, incluindo o prefixo da classe.
- Uma versão é composta de letras, dígitos, `.`, `_` e `-`: `2`, `2.1` ou `2026-12`.
- As rotas da classe declaradas com um `#[Route]` do Symfony também são versionadas.
- As rotas sem o atributo não têm versão, como `/health`: elas pertencem a todas as versões.

Várias versões geralmente ficam em vários controllers, para que cada uma evolua sozinha:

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

Uma rota que não muda entre as versões declara todas elas:

```php
#[Get('/authors', name: 'authors')]
#[ApiVersion('1', '2')]
public function authors(): array
```

Ela é então registrada uma vez por versão, como `/v1/authors` e `/v2/authors`.

O nome de uma rota versionada recebe o sufixo da sua versão: `authors_v1` e `authors_v2`, `books_show_v2`, ou `genres_v2.fr` para uma rota localizada. Dois controllers de duas versões podem então dar o mesmo nome a uma rota sem que um substitua o outro. Gere as suas URLs com o nome com sufixo; os aliases também recebem o sufixo.

O prefixo é definido com `ostrel.versioning.prefix`. Ele deve começar com `/` e conter `{version}`:

```yaml
# config/packages/ostrel.yaml
ostrel:
    versioning:
        prefix: /api/v{version}
```

## Um documento OpenAPI por versão

Cada versão tem o seu próprio documento [OpenAPI](openapi.md), com as rotas da versão e as rotas sem versão. O documento servido da versão `2` fica sob o prefixo da versão:

| Caminho | Documento |
|---|---|
| `/openapi.json` | As rotas sem versão |
| `/v1/openapi.json` | Versão 1 |
| `/v2/openapi.json` | Versão 2 |

```bash
php bin/console ostrel:openapi:dump --api-version=2
```

Comparar os documentos de duas versões na CI mostra o que mudou entre elas.

## Tornando uma versão obsoleta

Uma versão é marcada como obsoleta na configuração, uma única vez para todas as suas rotas:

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

Cada resposta de uma rota da versão 1, incluindo os erros, então informa o cliente:

```http
HTTP/1.1 200 OK
Deprecation: @1796083200
Sunset: Wed, 30 Jun 2027 00:00:00 GMT
Link: <https://example.com/migrate-to-v2>; rel="deprecation"
```

- `Deprecation` ([RFC 9745][rfc9745]) informa a data em que a versão se tornou obsoleta, como `@` seguido de um timestamp Unix. `since` é obrigatório.
- `Sunset` ([RFC 8594][rfc8594]) informa a data após a qual a versão pode deixar de responder. Ele é opcional, assim como `link`.
- As operações da versão são marcadas como `deprecated` no seu documento OpenAPI.

Coloque as versões entre aspas no YAML: sem aspas, `2.1` seria lido como um número. As datas são fixas, no formato `YYYY-MM-DD` ou RFC 3339 (`2026-12-01T00:00:00+00:00`), e verificadas quando a configuração é carregada: uma data relativa como `now` é recusada.

O design é descrito no [ADR 0023](../../adr/0023-api-versioning.md).

[rfc9745]: https://www.rfc-editor.org/rfc/rfc9745
[rfc8594]: https://www.rfc-editor.org/rfc/rfc8594
