---
title: Entitäten in Routen
description: Die Entität einer Route aus ihrem Pfad laden und aus den Antworten heraushalten.
source_blob: 056d50aa163c
---

Ostrel funktioniert mit jeder Datenquelle. Mit Doctrine ORM 3.7 oder höher und DoctrineBundle 3 kommt eine Bridge hinzu: Hilfsmittel für [Listen](lists.md) und einige Korrekturen an der Art, wie Symfony Entitäten lädt. Die Bridge ist aktiv, sobald das DoctrineBundle registriert ist, ohne dass etwas konfiguriert werden muss.

```bash
composer require symfony/orm-pack
```

## Die Entität einer Route laden

Symfony lädt die Entität, mit der ein Argument typisiert ist, aus dem Pfad. `{id:book}` liest das Argument `book` über sein Feld `id`:

```php
use App\Entity\Book;
use Ostrel\Attribute\Get;
use Ostrel\Attribute\Patch;

#[Get('/books/{id:book<\d+>}')]
public function show(Book $book): BookView
{
    return $this->objectMapper->map($book, BookView::class);
}

#[Patch('/books/{id:book<\d+>}')]
public function update(Book $book, #[MapRequestPayload] UpdateBook $input): BookView
{
    $this->objectMapper->map($input, $book);
    $this->entityManager->flush();

    return $this->objectMapper->map($book, BookView::class);
}
```

- Die Signatur sagt, was geladen wird: `Book $book` ist eine Abfrage, die vor der Methode ausgeführt wird. Ein anderes Feld der Entität funktioniert genauso: `{slug:book}`.
- Ein unbekannter Bezeichner ergibt ein `404`-Problem, bevor die Payload validiert wird.
- Nichts wird implizit gespeichert: Die Methode ruft `flush()` auf.
- Dasselbe funktioniert bei den Handlern von [Routen auf DTOs](../guides/dto-routes.md).

Für die übrigen Fälle, etwa mehrere Felder oder eine Repository-Methode mit Joins, verwendest du das Symfony-Attribut [`#[MapEntity]`][map-entity]. Um die Abfrage selbst auszuführen, typisierst du das Argument stattdessen als `int $id`.

### Was die Bridge ergänzt

- **Kein `500` bei einem fehlerhaften Wert.** PostgreSQL weigert sich, manche Werte mit einer Spalte zu vergleichen, etwa eine Zahl, die für eine Integer-Spalte zu groß ist, oder eine fehlerhafte UUID: Symfony antwortet dann mit `500`. Auf Ostrel-Routen ergeben diese Werte ein `404`-Problem, wie ein unbekannter Bezeichner. Übersetzt werden nur die durch den Wert verursachten Datenbankfehler.
- **OpenAPI.** Die Pfadvariablen erhalten den Typ der passenden Eigenschaft der Entität, und die Operation beschreibt ihre `404`-Antwort. Siehe [OpenAPI](../guides/openapi.md).

## Entitäten bleiben aus den Antworten heraus

Eine Entität auf einer Ostrel-Route zu serialisieren schlägt immer fehl, in jeder Umgebung:

```json
{
    "type": "about:blank",
    "title": "Internal Server Error",
    "status": 500,
    "detail": "The Doctrine entity \"App\\Entity\\Book\" cannot be serialized by an Ostrel route. Return an output DTO, or declare one with #[Serialize(map: ...)].",
    "instance": "urn:uuid:ea2f6d00-033f-42d7-bea4-408d18959eae"
}
```

Das obige `detail` wird im Debug-Modus angezeigt; in der Produktion sehen Clients nur `Internal Server Error`. Gib stattdessen ein Ausgabe-DTO zurück, erzeugt mit dem ObjectMapper wie oben oder mit der Option `map` von `#[Serialize]`: siehe [Antworten und Formate](../guides/responses.md#ausgabe-dtos).

Mit dem DoctrineBundle liest der Schutz die Doctrine-Metadaten: Er erfasst Entitäten, die mit Attributen, XML oder PHP gemappt sind, sowie die Proxys von Lazy-Entitäten.

## Den Code generieren

`ostrel:make:crud` schreibt einen Controller, die DTOs und den Filter einer Entität und nutzt dabei die Mechanismen dieser Seite und die [Listen](lists.md) der Bridge. Siehe [Maker-Befehle](../tools/maker.md).

Das Design ist in [ADR 0019](../../adr/0019-doctrine-bridge.md) beschrieben.

[map-entity]: https://symfony.com/doc/current/doctrine.html
