---
title: Teilaktualisierungen
description: PATCH-Routen schreiben, die ein fehlendes Feld von einem auf null gesetzten Feld unterscheiden.
source_blob: fa4ec49150e9
---

Eine `PATCH`-Anfrage enthält nur die zu ändernden Felder. Die Anwendung muss ein fehlendes Feld, das seinen Wert behält, von einem auf `null` gesetzten Feld unterscheiden, das ihn löscht. Ostrel fügt dafür keinen eigenen Typ hinzu: Eine einfache PHP-Klasse erledigt das, mit dem Serializer, dem Validator und dem ObjectMapper von Symfony.

## Die Payload

Die Payload einer `#[Patch]`-Route ist eine veränderliche Klasse, deren Eigenschaften einen Typ und **keinen Standardwert** haben:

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

Eine in der Payload fehlende Eigenschaft bleibt uninitialisiert. Der ObjectMapper überspringt uninitialisierte Eigenschaften, sodass die Entität nur die vom Client gesendeten Felder erhält:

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
| `{}` | unverändert | unverändert |
| `{"subtitle": "Part one"}` | unverändert | geändert |
| `{"subtitle": null}` | unverändert | gelöscht |
| `{"title": null}` | `422` | unverändert |
| `{"title": ""}` | `422` | unverändert |

Der Typ der Eigenschaft entscheidet, ob `null` akzeptiert wird: `string` lehnt es ab, `?string` löscht den Wert.

## `NotBlank(allowNull: true)`

Der Validator liest eine fehlende Eigenschaft als `null`. Ein einfaches `NotBlank` lehnt `null` ab und würde das Feld damit in jeder Anfrage zur Pflicht machen. `allowNull: true` lässt das fehlende Feld durch und lehnt den leeren String weiterhin ab:

| Deklaration | Fehlend | `null` | `""` |
|---|---|---|---|
| `#[NotBlank] public string $title;` | `422`, daher beim Kompilieren des Containers abgelehnt | `422` | `422` |
| `#[NotBlank(allowNull: true)] public string $title;` | unverändert | `422` | `422` |
| `#[NotBlank(allowNull: true)] public ?string $title;` | unverändert | gelöscht | `422` |

`NotNull` ist nicht nötig: Ein nicht nullbarer Typ lehnt `null` bereits ab.

## Beim Kompilieren geprüft

Diese Fehler blieben unbemerkt, deshalb prüft Ostrel die Payload jeder `#[Patch]`-Route beim Kompilieren des Containers. Abgelehnt werden:

- eine `readonly`-Eigenschaft, die nicht vom Konstruktor gesetzt wird: Der Serializer würde sie nie schreiben, und die Payload ginge ohne Fehler verloren;
- `NotBlank` ohne `allowNull: true` oder `NotNull` auf einer Eigenschaft ohne Standardwert: Ein fehlendes Feld würde abgewiesen.

```
The constraint "Symfony\Component\Validator\Constraints\NotBlank" of "App\Dto\Book\UpdateBook::$title",
mapped by the #[Patch] route of "App\Controller\BookController::update()", rejects the requests that do not
hold this field. Use "NotBlank(allowNull: true)": a type that is not nullable already rejects null.
```

Die Prüfung umfasst die als Services registrierten Controller und die Handler von [Routen auf DTOs](dto-routes.md). Eine von ihrem Konstruktor initialisierte Payload bleibt erlaubt, wenn die Anwendung die Unterscheidung nicht braucht.

## Die Payload selbst lesen

Das Lesen einer uninitialisierten Eigenschaft wirft einen `Error`. Ohne ObjectMapper prüfst du sie vorher:

```php
$class = new \ReflectionClass($input);
if ($class->getProperty('subtitle')->isInitialized($input)) {
    $book->setSubtitle($input->subtitle);
}
```

## OpenAPI

Im [OpenAPI-Dokument](openapi.md) hat die Payload einer `#[Patch]`-Operation keine erforderliche Eigenschaft. Eine Klasse, die auch von einer anderen Operation verwendet wird, erhält ein zweites Schema mit dem Suffix `-Partial`, wenn sich die erforderlichen Eigenschaften unterscheiden.

## Grenzen

- Nur die Felder der obersten Ebene sind partiell: Ein verschachteltes Objekt wird als Ganzes ersetzt, anders als bei [JSON Merge Patch][rfc7396].
- [JSON Patch][rfc6902], eine Liste von Operationen, wird nicht unterstützt.
- XML kennt kein `null`: Ein Client, der XML sendet, kann kein Feld löschen.

Das Design ist in [ADR 0018](../../adr/0018-partial-updates.md) beschrieben.

[rfc7396]: https://www.rfc-editor.org/rfc/rfc7396
[rfc6902]: https://www.rfc-editor.org/rfc/rfc6902
