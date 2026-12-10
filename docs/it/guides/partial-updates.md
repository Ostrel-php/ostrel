---
title: Aggiornamenti parziali
description: Scrivere rotte PATCH che distinguono un campo assente da un campo impostato a null.
source_blob: fa4ec49150e9
---

Una richiesta `PATCH` contiene solo i campi da modificare. L'applicazione deve distinguere un campo assente, che mantiene il suo valore, da un campo impostato a `null`, che lo cancella. Ostrel non aggiunge alcun tipo per questo: basta una semplice classe PHP, con il Serializer, il Validator e l'ObjectMapper di Symfony.

## Il payload

Il payload di una rotta `#[Patch]` è una classe mutabile le cui proprietà hanno un tipo e **nessun valore predefinito**:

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

Una proprietà assente dal payload resta non inizializzata. ObjectMapper salta le proprietà non inizializzate, quindi l'entità riceve solo i campi inviati dal client:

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
| `{}` | invariato | invariato |
| `{"subtitle": "Part one"}` | invariato | modificato |
| `{"subtitle": null}` | invariato | cancellato |
| `{"title": null}` | `422` | invariato |
| `{"title": ""}` | `422` | invariato |

È il tipo della proprietà a decidere se `null` è accettato: `string` lo rifiuta, `?string` cancella il valore.

## `NotBlank(allowNull: true)`

Il Validator legge una proprietà assente come `null`. Un semplice `NotBlank` rifiuta `null`, quindi renderebbe il campo obbligatorio in ogni richiesta. `allowNull: true` lascia passare il campo assente, e rifiuta comunque la stringa vuota:

| Dichiarazione | Assente | `null` | `""` |
|---|---|---|---|
| `#[NotBlank] public string $title;` | `422`, quindi rifiutata alla compilazione del container | `422` | `422` |
| `#[NotBlank(allowNull: true)] public string $title;` | invariato | `422` | `422` |
| `#[NotBlank(allowNull: true)] public ?string $title;` | invariato | cancellato | `422` |

`NotNull` non serve: un tipo non nullable rifiuta già `null`.

## Verificato in fase di compilazione

Questi errori passerebbero inosservati, quindi Ostrel verifica il payload di ogni rotta `#[Patch]` alla compilazione del container. Rifiuta:

- una proprietà `readonly` non impostata dal costruttore: il Serializer non la scriverebbe mai, e il payload andrebbe perso senza errori;
- `NotBlank` senza `allowNull: true`, oppure `NotNull`, su una proprietà senza valore predefinito: un campo assente verrebbe rifiutato.

```
The constraint "Symfony\Component\Validator\Constraints\NotBlank" of "App\Dto\Book\UpdateBook::$title",
mapped by the #[Patch] route of "App\Controller\BookController::update()", rejects the requests that do not
hold this field. Use "NotBlank(allowNull: true)": a type that is not nullable already rejects null.
```

La verifica copre i controller registrati come servizi e gli handler delle [rotte sui DTO](dto-routes.md). Un payload inizializzato dal suo costruttore resta consentito, quando l'applicazione non ha bisogno della distinzione.

## Leggere il payload da sé

Leggere una proprietà non inizializzata lancia un `Error`. Senza ObjectMapper, verificala prima:

```php
$class = new \ReflectionClass($input);
if ($class->getProperty('subtitle')->isInitialized($input)) {
    $book->setSubtitle($input->subtitle);
}
```

## OpenAPI

Nel [documento OpenAPI](openapi.md), il payload di un'operazione `#[Patch]` non ha proprietà obbligatorie. Una classe usata anche da un'altra operazione riceve un secondo schema, con il suffisso `-Partial`, quando le proprietà obbligatorie differiscono.

## Limiti

- Solo i campi di primo livello sono parziali: un oggetto annidato viene sostituito per intero, a differenza di [JSON Merge Patch][rfc7396].
- [JSON Patch][rfc6902], una lista di operazioni, non è supportato.
- XML non ha `null`: un client che invia XML non può cancellare un campo.

La progettazione è descritta nell'[ADR 0018](../../adr/0018-partial-updates.md).

[rfc7396]: https://www.rfc-editor.org/rfc/rfc7396
[rfc6902]: https://www.rfc-editor.org/rfc/rfc6902
