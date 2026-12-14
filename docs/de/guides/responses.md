---
title: Antworten und Formate
description: Wie Ostrel den von einem Controller zurückgegebenen Wert in eine Antwort verwandelt.
source_blob: a01d8f3e4d36
---

Auf einer Ostrel-Route gibt der Controller einen Wert zurück, und Ostrel serialisiert ihn im vom Client angeforderten Format. Diese Seite beschreibt die Regeln. Sie gelten für die mit einem Ostrel-Attribut deklarierten Routen, auf einem Controller oder auf einem DTO; eine nur mit dem Symfony-Attribut `#[Route]` deklarierte Route bleibt unverändert.

## Statuscode

Der Statuscode wird in dieser Reihenfolge bestimmt:

1. das Argument `status` des Routen-Attributs, etwa `#[Post('/books', status: 201)]`;
2. der `code` eines Symfony-Attributs `#[Serialize]` auf dem Controller, `200`, wenn nicht angegeben;
3. `204 No Content`, wenn der Controller `null` zurückgibt oder `void` ist;
4. `200 OK`.

Ein Ergebnis `null` ergibt immer einen leeren Body. Eine vom Controller zurückgegebene `Response` wird unverändert gesendet, mit ihrem eigenen Status.

## Formate

Das Format wird anhand des `Accept`-Headers ausgehandelt, unter den in `ostrel.view.formats` aktivierten Formaten:

| Format | Medientyp |
|---|---|
| `json` | `application/json` |
| `xml` | `application/xml` |

```bash
curl -H 'Accept: application/xml' https://api.example.com/books/1
```

```xml
<?xml version="1.0"?>
<response><id>1</id><title>Dune</title><author>Frank Herbert</author></response>
```

- Ohne `Accept`-Header ist die Antwort in JSON.
- Akzeptiert der Client mehrere Formate mit derselben Qualität, entscheidet die Reihenfolge von `ostrel.view.formats`.
- Die Antwort trägt den vom Client angeforderten Medientyp, etwa `text/xml`, oder den Standardtyp, wenn der Client einen Platzhalter gesendet hat.
- Ist keines der aktivierten Formate akzeptabel, ist die Antwort ein Problem `406 Not Acceptable`. Es wird gesendet, bevor der Controller läuft, sodass nichts verändert wird. Die von der Firewall geprüften Anmeldedaten, etwa durch `access_control`, kommen zuerst: Ein Client ohne sie erhält ein `401`. `#[IsGranted]` wird später geprüft, mit dem Controller, also nach dem `406`.
- Ein von der Route über das Argument `format` festgelegtes Format hat Vorrang.
- Ausgehandelte Antworten tragen einen Header `Vary: Accept`.
- Ein Controller, der nichts zu serialisieren deklariert, mit einem Rückgabetyp `Response`, `void`, `never` oder `null`, wird nicht ausgehandelt: Ein `DELETE`, das mit `204` antwortet, akzeptiert jeden `Accept`-Header.

Eine Route, die ein anderes Format sendet, etwa einen CSV-Export, gibt eine `Response` zurück und legt ihr Format fest, was auch das Format ihrer Fehler bestimmt:

```php
#[Get('/books/export', format: 'csv')]
public function export(): Response
{
    return new Response($csv, 200, ['Content-Type' => 'text/csv']);
}
```

Browser senden `application/xml` mit einer höheren Qualität als `*/*`: Eine im Browser geöffnete Seite erhält XML. So lieferst du nur JSON aus:

```yaml
# config/packages/ostrel.yaml
ostrel:
    view:
        formats: [json]
```

JSON wird ohne Escaping von Schrägstrichen und Unicode-Zeichen geschrieben: `/books` und `é` bleiben, wie sie sind, statt `\/books` und `\u00e9`.

Request-Payloads werden von `#[MapRequestPayload]` gemäß ihrem `Content-Type` dekodiert, in JSON oder XML.

Das Format spielt beim Routing keine Rolle: Zwei Routen auf demselben Pfad, etwa eine HTML-Seite und eine API-Route, lassen sich nicht über den `Accept`-Header unterscheiden. Die zuerst deklarierte antwortet. Stelle die API unter einem eigenen Pfad bereit, etwa `/api` oder einem [Versionspräfix](versioning.md).

## Ausgabe-DTOs

Eine Entität wird nie direkt serialisiert: Die Antwort enthält, was ein Ausgabe-DTO[^dto] deklariert, und nichts weiter. Es gibt zwei Wege, es zu erzeugen.

Erzeuge es im Controller:

```php
#[Get('/books/{id}')]
public function show(Book $book): BookView
{
    return BookView::from($book);
}
```

Oder gib die Entität zurück und deklariere das DTO mit der Option `map` von `#[Serialize]`. Der Symfony-[ObjectMapper][object-mapper] kopiert dann die gleichnamigen Eigenschaften:

```php
use Symfony\Component\HttpKernel\Attribute\Serialize;

#[Get('/books/{id}')]
#[Serialize(map: BookView::class)]
public function show(Book $book): Book
{
    return $book;
}
```

Bei einer [Collection](collections.md) wird `map` auf jeden Eintrag angewendet.

### Der Schutz vor Entitäten

Eine Doctrine-Entität auf einer Ostrel-Route zu serialisieren schlägt immer fehl, in jeder Umgebung:

```
The Doctrine entity "App\Entity\Book" cannot be serialized by an Ostrel route. Return an output DTO, or declare one with #[Serialize(map: ...)].
```

Der Schutz findet auch eine in einem DTO verschachtelte Entität. Er gilt nur für die Antworten von Ostrel-Routen: Die übrigen Verwendungen des Serializers in deiner Anwendung sind nicht betroffen. Gestreamte Antworten (`stream: true`) werden nicht geprüft.

## Optionen von `#[Serialize]`

Das Symfony-Attribut `#[Serialize]` bleibt auf dem Controller einer Ostrel-Route verfügbar, für das, was Ostrel nicht festlegt:

```php
#[Get('/books/{id}')]
#[Serialize(headers: ['Cache-Control' => 'max-age=60'], context: ['groups' => ['public']])]
public function show(Book $book): BookView
```

Ostrel liest es und übernimmt seine Optionen `headers`, `context`, `map` und `stream`. Ein im `context` angegebenes `json_encode_options` ersetzt die JSON-Optionen von Ostrel.

## Ohne die View-Schicht

`ostrel.view.enabled: false` schaltet diese Regeln ab: Controller geben dann ihre eigene `Response` zurück. Das Argument `status` und `#[GetList]` benötigen die View-Schicht, ihre Verwendung ist daher beim Kompilieren des Containers ein Fehler. Siehe [Konfiguration](../configuration.md).

Das Design ist in [ADR 0009](../../adr/0009-view-layer.md) beschrieben.

[^dto]: Data Transfer Object: ein einfaches Objekt, das Daten zwischen HTTP und der Anwendung transportiert.

[object-mapper]: https://symfony.com/doc/current/object_mapper.html
