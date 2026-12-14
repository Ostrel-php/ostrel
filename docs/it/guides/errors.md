---
title: Errori
description: Ogni errore restituito come problema RFC 9457, e come dichiarare i propri.
source_blob: 6ebb99e58b85
---

Ogni errore di un'API Ostrel viene restituito come problema, il formato della [RFC 9457][rfc9457] (Problem Details for HTTP APIs). Questo vale anche per gli errori di validazione e per le richieste che non corrispondono ad alcuna rotta.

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

## Membri

| Membro | Valore |
|---|---|
| `type` | Il tipo di problema dell'eccezione, `about:blank` se non ne ha uno |
| `title` | Il titolo del tipo di problema, altrimenti la reason phrase dello stato, come `Not Found` |
| `status` | Il codice di stato della risposta |
| `detail` | Il messaggio dell'eccezione, quando è destinato ai client (vedi sotto) |
| `instance` | Un identificativo di correlazione, vedi sotto |

In modalità debug, Symfony aggiunge la classe dell'eccezione e il suo stack trace.

## Formati

I problemi seguono il formato della risposta, negoziato a partire dall'header `Accept` (vedi [Risposte e formati](responses.md)):

| Formato | Media type |
|---|---|
| JSON | `application/problem+json` |
| XML | `application/problem+xml`, con una radice `<problem xmlns="urn:ietf:rfc:7807">` |

Quando il client non accetta alcun formato attivo, il problema viene inviato in JSON.

## Dichiarare un tipo di problema

Un'eccezione della tua applicazione dichiara il proprio tipo di problema con `#[Problem]`:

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

Lanciata da un controller, produce:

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

| Argomento | Significato | Predefinito |
|---|---|---|
| `type` | URI che identifica il tipo di problema | `about:blank` |
| `title` | Breve sintesi del tipo di problema | La reason phrase dello stato |
| `status` | Codice di stato della risposta | Lo stato dell'eccezione, `500` se non è un'eccezione HTTP |

- Il messaggio dell'eccezione diventa `detail`.
- Le sue proprietà pubbliche diventano membri di estensione, come `bookId`.
- Le sottoclassi ereditano l'attributo.
- Uno stato impostato per l'eccezione sotto `framework.exceptions` ha la precedenza su `status`.

## Messaggi mantenuti privati

Il messaggio di un'eccezione può contenere informazioni interne, come il nome di una classe o una query. Per questo il messaggio viene inviato come `detail` solo quando è destinato ai client:

- eccezioni che portano `#[Problem]`, incluse quelle lanciate da Ostrel;
- errori di validazione.

Le altre eccezioni ricevono la reason phrase del loro stato, come `Internal Server Error`, a meno che la modalità debug non sia attiva.

## Identificativo di correlazione

Quando l'eccezione non imposta `instance`, Ostrel lo valorizza con un nuovo identificativo, `urn:uuid:` seguito da un UUID. Un client può comunicarlo al tuo supporto, che ritrova l'errore nei log: con Monolog, il record di log dell'eccezione lo contiene come `problem_instance` nei suoi dati `extra`.

Un'eccezione imposta il proprio `instance` con una proprietà pubblica `instance`. Per non inviare alcun identificativo:

```yaml
# config/packages/ostrel.yaml
ostrel:
    errors:
        instance: none
```

## Errori di validazione

I vincoli dichiarati sui DTO mappati da `#[MapRequestPayload]`, `#[MapQueryString]` e `#[MapFilter]` vengono verificati dal Validator di Symfony. Un fallimento produce un problema con il membro `violations` di Symfony, mostrato all'inizio di questa pagina.

| Errore | Stato |
|---|---|
| Payload che non può essere decodificato | `400` |
| Payload in un formato non supportato | `415` |
| Payload che non supera la validazione | `422` |
| Filtro, ordinamento o paginazione che non supera la validazione | `400` |

## Limitare i problemi all'API

Per impostazione predefinita, ogni richiesta riceve risposte in formato problema. Un'applicazione che serve anche pagine HTML può limitarle ad alcuni percorsi, con espressioni regolari:

```yaml
# config/packages/ostrel.yaml
ostrel:
    errors:
        paths: ['^/api/']
```

Le espressioni non sono ancorate: `/api` corrisponde anche a `/docs/api-guide`. Falle iniziare con `^`.

Si usa il percorso anziché la rotta, poiché una richiesta che non corrisponde ad alcuna rotta non ha una rotta. Le altre richieste mantengono le pagine di errore di Symfony.

`ostrel.errors.enabled: false` disattiva completamente i problemi. Vedi [Configurazione](../configuration.md).

La progettazione è descritta nell'[ADR 0010](../../adr/0010-error-handling.md).

[rfc9457]: https://www.rfc-editor.org/rfc/rfc9457
