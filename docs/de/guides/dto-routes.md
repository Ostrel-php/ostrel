---
title: Routen auf DTOs
description: Eine Route auf dem DTO deklarieren, das sie annimmt, verarbeitet von einer aufrufbaren Klasse.
source_blob: 43a19ecafb30
---

Eine Route kann statt auf einem Controller auf dem Eingabe-DTO[^dto] deklariert werden, das sie annimmt. Das DTO zeigt dann seinen gesamten HTTP-Vertrag an einer Stelle: Pfad, Methode und Payload.

```php
namespace App\Dto\Book;

use App\Handler\RenameBookHandler;
use Ostrel\Attribute\Put;
use Symfony\Component\Validator\Constraints as Assert;

#[Put('/books/{id}/title', name: 'book_rename', handler: RenameBookHandler::class)]
final readonly class RenameBook
{
    public function __construct(
        #[Assert\NotBlank]
        public string $title,
    ) {
    }
}
```

Das Argument `handler` benennt die Klasse, die die Route verarbeitet. Sie ist ein aufrufbarer (invokable) Service und wird wie ein Controller geschrieben:

```php
namespace App\Handler;

use App\Dto\Book\BookView;
use App\Dto\Book\RenameBook;
use App\Exception\BookNotFound;
use App\Repository\BookRepository;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;

final readonly class RenameBookHandler
{
    public function __construct(private BookRepository $books)
    {
    }

    public function __invoke(int $id, #[MapRequestPayload] RenameBook $input): BookView
    {
        $book = $this->books->find($id) ?? throw new BookNotFound($id);
        $book->rename($input->title);

        return BookView::from($book);
    }
}
```

Der Handler ist der Controller der Route: `debug:router` zeigt ihn an, und er lässt sich wie jeder Controller debuggen. Ostrel stellt nie einen generischen Controller bereit.

## Die Routen laden

Die auf DTOs deklarierten Routen werden von der Ressource `ostrel.dto_routes` geladen. Das Flex-Recipe importiert sie in `config/routes/ostrel.yaml`:

```yaml
ostrel_dto_routes:
    resource: ostrel.dto_routes
```

Die DTOs werden per Autokonfiguration gefunden: Sie müssen in einem Verzeichnis liegen, das als Services geladen wird, was in einer Symfony-Anwendung für `src/` gilt. Sie werden aus dem Container ausgeschlossen: Ein DTO ist nie ein Service.

## Regeln

- Der Handler befüllt das DTO selbst, mit `#[MapRequestPayload]` für eine Payload oder `#[MapQueryString]` für einen Query-String. Nichts wird implizit befüllt.
- Pfadparameter sind Argumente des Handlers (`int $id`), nie Eigenschaften des DTOs: Das DTO beschreibt ausschließlich die Payload.
- Die Attribute sind wiederholbar: Ein DTO, das von mehreren Routen verwendet wird, deklariert jede davon, jeweils mit eigenem Handler.
- Eine Route ohne `name` erhält den Namen, den Symfony einem aufrufbaren Controller gibt, abgeleitet von der Handler-Klasse.
- `handler` ist nur auf einer Klasse erlaubt. Auf einer Controller-Methode ist es ein Fehler.
- Controller und DTOs können in derselben Anwendung Routen deklarieren.

Das Kompilieren des Containers schlägt mit einer Meldung, die die Klasse nennt, fehl, wenn ein Handler kein Service ist, keine öffentliche Methode `__invoke()` hat, kein mit dem DTO typisiertes Argument hat oder selbst Routen deklariert.

## Wann man es einsetzt

Routen auf Controllern gruppieren die Operationen einer Ressource; Routen auf DTOs halten eine Operation pro Klasse. Beide erhalten dieselben Funktionen: [Antworten](responses.md), [Fehler](errors.md), [Collections](collections.md) mit `#[GetList]` auf einem Filter-DTO und [OpenAPI](openapi.md).

`ostrel:make:dto` generiert das DTO und `ostrel:make:handler` den Handler, wobei dessen Route auf dem DTO deklariert wird.

Das Design ist in [ADR 0008](../../adr/0008-dto-routes.md) beschrieben.

[^dto]: Data Transfer Object: ein einfaches Objekt, das Daten zwischen HTTP und der Anwendung transportiert.
