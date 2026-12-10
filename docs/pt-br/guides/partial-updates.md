---
title: Atualizações parciais
description: Escreva rotas PATCH que distinguem um campo ausente de um campo definido como null.
source_blob: fa4ec49150e9
---

Uma requisição `PATCH` contém apenas os campos a alterar. A aplicação precisa distinguir um campo ausente, que mantém o seu valor, de um campo definido como `null`, que o apaga. O Ostrel não adiciona nenhum tipo para isso: uma classe PHP simples resolve, com o Serializer, o Validator e o ObjectMapper do Symfony.

## O payload

O payload de uma rota `#[Patch]` é uma classe mutável cujas propriedades têm um tipo e **nenhum valor padrão**:

```php
namespace App\Dto\Book;

use Symfony\Component\Validator\Constraints as Assert;

final class UpdateBook
{
    #[Assert\NotBlank(allowNull: true)]
    public string $title;

    #[Assert\Length(max: 200)]
    public ?string $subtitle;
}
```

Uma propriedade ausente do payload permanece não inicializada. O ObjectMapper ignora as propriedades não inicializadas, então a entidade só recebe os campos enviados pelo cliente:

```php
use Ostrel\Attribute\Patch;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\ObjectMapper\ObjectMapperInterface;

#[Patch('/books/{id:book}')]
public function update(Book $book, #[MapRequestPayload] UpdateBook $input): BookView
{
    $this->objectMapper->map($input, $book);
    $this->entityManager->flush();

    return BookView::from($book);
}
```

| Payload | `title` | `subtitle` |
|---|---|---|
| `{}` | inalterado | inalterado |
| `{"subtitle": "Part one"}` | inalterado | alterado |
| `{"subtitle": null}` | inalterado | apagado |
| `{"title": null}` | `422` | inalterado |
| `{"title": ""}` | `422` | inalterado |

O tipo da propriedade decide se `null` é aceito: `string` o recusa, `?string` apaga o valor.

## `NotBlank(allowNull: true)`

O Validator lê uma propriedade ausente como `null`. Um `NotBlank` simples recusa `null`, então tornaria o campo obrigatório em toda requisição. `allowNull: true` deixa passar o campo ausente e continua recusando a string vazia:

| Declaração | Ausente | `null` | `""` |
|---|---|---|---|
| `#[NotBlank] public string $title;` | `422`, por isso recusado na compilação do container | `422` | `422` |
| `#[NotBlank(allowNull: true)] public string $title;` | inalterado | `422` | `422` |
| `#[NotBlank(allowNull: true)] public ?string $title;` | inalterado | apagado | `422` |

`NotNull` não é necessário: um tipo não anulável já recusa `null`.

## Verificado em tempo de compilação

Esses erros passariam despercebidos, então o Ostrel verifica o payload de cada rota `#[Patch]` na compilação do container. Ele recusa:

- uma propriedade `readonly` não definida pelo construtor: o Serializer nunca a escreveria, e o payload seria perdido sem nenhum erro;
- `NotBlank` sem `allowNull: true`, ou `NotNull`, em uma propriedade sem valor padrão: um campo ausente seria recusado.

```
The constraint "Symfony\Component\Validator\Constraints\NotBlank" of "App\Dto\Book\UpdateBook::$title",
mapped by the #[Patch] route of "App\Controller\BookController::update()", rejects the requests that do not
hold this field. Use "NotBlank(allowNull: true)": a type that is not nullable already rejects null.
```

A verificação abrange os controllers registrados como serviços e os handlers das [rotas em DTOs](dto-routes.md). Um payload inicializado pelo seu construtor continua permitido, quando a aplicação não precisa dessa distinção.

## Lendo o payload você mesmo

Ler uma propriedade não inicializada lança um `Error`. Sem o ObjectMapper, verifique-a antes:

```php
$class = new \ReflectionClass($input);
if ($class->getProperty('subtitle')->isInitialized($input)) {
    $book->setSubtitle($input->subtitle);
}
```

## OpenAPI

No [documento OpenAPI](openapi.md), o payload de uma operação `#[Patch]` não tem nenhuma propriedade obrigatória. Uma classe também usada por outra operação recebe um segundo schema, com o sufixo `-Partial`, quando as propriedades obrigatórias diferem.

## Limites

- Apenas os campos de primeiro nível são parciais: um objeto aninhado é substituído por inteiro, ao contrário do [JSON Merge Patch][rfc7396].
- O [JSON Patch][rfc6902], uma lista de operações, não é suportado.
- O XML não tem `null`: um cliente que envia XML não consegue apagar um campo.

O design é descrito no [ADR 0018](../../adr/0018-partial-updates.md).

[rfc7396]: https://www.rfc-editor.org/rfc/rfc7396
[rfc6902]: https://www.rfc-editor.org/rfc/rfc6902
