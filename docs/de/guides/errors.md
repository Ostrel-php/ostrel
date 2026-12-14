---
title: Fehler
description: Jeder Fehler als Problem nach RFC 9457 beantwortet, und wie du eigene deklarierst.
source_blob: 6ebb99e58b85
---

Jeder Fehler einer Ostrel-API wird als Problem beantwortet, im Format von [RFC 9457][rfc9457] (Problem Details for HTTP APIs). Das gilt auch für Validierungsfehler und Anfragen, auf die keine Route passt.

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

## Member

| Member | Wert |
|---|---|
| `type` | Der Problemtyp der Exception, `about:blank`, wenn sie keinen hat |
| `title` | Der Titel des Problemtyps, andernfalls die Reason Phrase des Status, etwa `Not Found` |
| `status` | Der Statuscode der Antwort |
| `detail` | Die Meldung der Exception, wenn sie für Clients bestimmt ist (siehe unten) |
| `instance` | Ein Korrelationsbezeichner, siehe unten |

Im Debug-Modus ergänzt Symfony die Klasse der Exception und ihren Stacktrace.

## Formate

Probleme folgen dem Format der Antwort, das anhand des `Accept`-Headers ausgehandelt wird (siehe [Antworten und Formate](responses.md)):

| Format | Medientyp |
|---|---|
| JSON | `application/problem+json` |
| XML | `application/problem+xml`, mit einem Wurzelelement `<problem xmlns="urn:ietf:rfc:7807">` |

Akzeptiert der Client keines der aktivierten Formate, wird das Problem in JSON gesendet.

## Einen Problemtyp deklarieren

Eine Exception deiner Anwendung deklariert ihren Problemtyp mit `#[Problem]`:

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

Von einem Controller geworfen, ergibt sie:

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

| Argument | Bedeutung | Standard |
|---|---|---|
| `type` | URI, die den Problemtyp identifiziert | `about:blank` |
| `title` | Kurze Zusammenfassung des Problemtyps | Die Reason Phrase des Status |
| `status` | Statuscode der Antwort | Der Status der Exception, `500`, wenn sie keine HTTP-Exception ist |

- Die Meldung der Exception wird zu `detail`.
- Ihre öffentlichen Eigenschaften werden zu Erweiterungs-Membern, etwa `bookId`.
- Unterklassen erben das Attribut.
- Ein unter `framework.exceptions` für die Exception festgelegter Status hat Vorrang vor `status`.

## Vertraulich gehaltene Meldungen

Die Meldung einer Exception kann interne Informationen enthalten, etwa einen Klassennamen oder eine Abfrage. Deshalb wird die Meldung nur dann als `detail` gesendet, wenn sie für Clients bestimmt ist:

- Exceptions mit `#[Problem]`, einschließlich der von Ostrel geworfenen;
- Validierungsfehler.

Andere Exceptions erhalten die Reason Phrase ihres Status, etwa `Internal Server Error`, sofern der Debug-Modus nicht aktiv ist.

## Korrelationsbezeichner

Setzt die Exception `instance` nicht, füllt Ostrel es mit einem neuen Bezeichner: `urn:uuid:` gefolgt von einer UUID. Ein Client kann ihn an deinen Support senden, der den Fehler in den Logs findet: Mit Monolog enthält der Log-Eintrag der Exception ihn als `problem_instance` in seinen `extra`-Daten.

Eine Exception setzt ihr eigenes `instance` über eine öffentliche Eigenschaft `instance`. So sendest du überhaupt keinen Bezeichner:

```yaml
# config/packages/ostrel.yaml
ostrel:
    errors:
        instance: none
```

## Validierungsfehler

Constraints, die auf den von `#[MapRequestPayload]`, `#[MapQueryString]` und `#[MapFilter]` befüllten DTOs deklariert sind, werden vom Symfony Validator geprüft. Ein Fehlschlag ergibt ein Problem mit dem Symfony-Member `violations`, wie oben auf dieser Seite gezeigt.

| Fehler | Status |
|---|---|
| Payload, die nicht dekodiert werden kann | `400` |
| Payload in einem nicht unterstützten Format | `415` |
| Payload, die die Validierung nicht besteht | `422` |
| Filter, Sortierung oder Paginierung, die die Validierung nicht bestehen | `400` |

## Probleme auf die API beschränken

Standardmäßig erhält jede Anfrage Problem-Antworten. Eine Anwendung, die auch HTML-Seiten ausliefert, kann sie mit regulären Ausdrücken auf bestimmte Pfade beschränken:

```yaml
# config/packages/ostrel.yaml
ostrel:
    errors:
        paths: ['^/api/']
```

Die Ausdrücke sind nicht verankert: `/api` passt auch auf `/docs/api-guide`. Beginne sie mit `^`.

Es wird der Pfad statt der Route verwendet, da eine Anfrage, auf die keine Route passt, keine Route hat. Die übrigen Anfragen behalten die Fehlerseiten von Symfony.

`ostrel.errors.enabled: false` schaltet Probleme vollständig ab. Siehe [Konfiguration](../configuration.md).

Das Design ist in [ADR 0010](../../adr/0010-error-handling.md) beschrieben.

[rfc9457]: https://www.rfc-editor.org/rfc/rfc9457
