---
title: Erros
description: Todo erro respondido como um problema da RFC 9457, e como declarar os seus próprios.
source_blob: 6ebb99e58b85
---

Todo erro de uma API Ostrel é respondido como um problema, o formato da [RFC 9457][rfc9457] (Problem Details for HTTP APIs). Isso inclui os erros de validação e as requisições que não correspondem a nenhuma rota.

```json
{
    "type": "https://symfony.com/errors/validation",
    "title": "Validation Failed",
    "status": 422,
    "detail": "title: This value should not be blank.",
    "instance": "urn:uuid:65c5ddec-e328-41e3-a9c2-61827ccfe66f",
    "violations": [
        {
            "propertyPath": "title",
            "title": "This value should not be blank.",
            "template": "This value should not be blank.",
            "parameters": {"{{ value }}": "\"\""},
            "type": "urn:uuid:c1051bb4-d103-4f74-8988-acbcafc7fdc3"
        }
    ]
}
```

## Membros

| Membro | Valor |
|---|---|
| `type` | O tipo de problema da exceção, `about:blank` quando ela não tem nenhum |
| `title` | O título do tipo de problema; caso contrário, a frase de motivo do status, como `Not Found` |
| `status` | O código de status da resposta |
| `detail` | A mensagem da exceção, quando ela é destinada aos clientes (veja abaixo) |
| `instance` | Um identificador de correlação, veja abaixo |

No modo debug, o Symfony adiciona a classe da exceção e o seu stack trace.

## Formatos

Os problemas seguem o formato da resposta, negociado a partir do cabeçalho `Accept` (veja [Respostas e formatos](responses.md)):

| Formato | Media type |
|---|---|
| JSON | `application/problem+json` |
| XML | `application/problem+xml`, com uma raiz `<problem xmlns="urn:ietf:rfc:7807">` |

Quando o cliente não aceita nenhum formato ativado, o problema é enviado em JSON.

## Declarando um tipo de problema

Uma exceção da sua aplicação declara o seu tipo de problema com `#[Problem]`:

```php
namespace App\Exception;

use Ostrel\Attribute\Problem;

#[Problem(type: 'https://api.example.com/problems/book-not-found', title: 'Book not found', status: 404)]
final class BookNotFound extends \RuntimeException
{
    public function __construct(public readonly int $bookId)
    {
        parent::__construct(\sprintf('No book has the identifier %d.', $bookId));
    }
}
```

Lançada por um controller, ela gera:

```json
{
    "type": "https://api.example.com/problems/book-not-found",
    "title": "Book not found",
    "status": 404,
    "detail": "No book has the identifier 99.",
    "instance": "urn:uuid:25dfd9e2-c237-487e-ab38-0e56081d261e",
    "bookId": 99
}
```

| Argumento | Significado | Padrão |
|---|---|---|
| `type` | URI que identifica o tipo de problema | `about:blank` |
| `title` | Resumo curto do tipo de problema | A frase de motivo do status |
| `status` | Código de status da resposta | O status da exceção, `500` quando não é uma exceção HTTP |

- A mensagem da exceção se torna `detail`.
- As suas propriedades públicas se tornam membros de extensão, como `bookId`.
- As subclasses herdam o atributo.
- Um status definido para a exceção em `framework.exceptions` tem precedência sobre `status`.

## Mensagens mantidas privadas

Uma mensagem de exceção pode conter informações internas, como um nome de classe ou uma consulta. Por isso, a mensagem só é enviada como `detail` quando é destinada aos clientes:

- exceções que carregam `#[Problem]`, incluindo as lançadas pelo Ostrel;
- erros de validação.

As outras exceções recebem a frase de motivo do seu status, como `Internal Server Error`, a menos que o modo debug esteja ativado.

## Identificador de correlação

Quando a exceção não define `instance`, o Ostrel o preenche com um novo identificador, `urn:uuid:` seguido de um UUID. Um cliente pode enviá-lo ao seu suporte, que encontra o erro nos logs: com o Monolog, o registro de log da exceção o contém como `problem_instance` nos seus dados `extra`.

Uma exceção define o seu próprio `instance` com uma propriedade pública `instance`. Para não enviar nenhum identificador:

```yaml
# config/packages/ostrel.yaml
ostrel:
    errors:
        instance: none
```

## Erros de validação

As restrições declaradas nos DTOs mapeados por `#[MapRequestPayload]`, `#[MapQueryString]` e `#[MapFilter]` são verificadas pelo Validator do Symfony. Uma falha gera um problema com o membro `violations` do Symfony, mostrado no início desta página.

| Erro | Status |
|---|---|
| Payload que não pode ser decodificado | `400` |
| Payload em um formato não suportado | `415` |
| Payload que falha na validação | `422` |
| Filtro, ordenação ou paginação que falha na validação | `400` |

## Restringindo os problemas à API

Por padrão, toda requisição recebe respostas de problema. Uma aplicação que também serve páginas HTML pode restringi-las a alguns caminhos, com expressões regulares:

```yaml
# config/packages/ostrel.yaml
ostrel:
    errors:
        paths: ['^/api/']
```

As expressões não são ancoradas: `/api` também corresponde a `/docs/api-guide`. Comece-as com `^`.

O caminho é usado em vez da rota, já que uma requisição que não corresponde a nenhuma rota não tem rota. As outras requisições mantêm as páginas de erro do Symfony.

`ostrel.errors.enabled: false` desativa completamente os problemas. Veja [Configuração](../configuration.md).

O design é descrito no [ADR 0010](../../adr/0010-error-handling.md).

[rfc9457]: https://www.rfc-editor.org/rfc/rfc9457
