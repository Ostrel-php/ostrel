---
title: Risposte e formati
description: Come Ostrel trasforma il valore restituito da un controller in una risposta.
source_blob: a01d8f3e4d36
---

Su una rotta Ostrel, il controller restituisce un valore e Ostrel lo serializza, nel formato richiesto dal client. Questa pagina descrive le regole. Si applicano alle rotte dichiarate con un attributo Ostrel, su un controller o su un DTO; una rotta dichiarata soltanto con l'attributo `#[Route]` di Symfony non viene modificata.

## Codice di stato

Il codice di stato viene scelto in quest'ordine:

1. l'argomento `status` dell'attributo della rotta, come `#[Post('/books', status: 201)]`;
2. il `code` di un attributo `#[Serialize]` di Symfony sul controller, `200` se non indicato;
3. `204 No Content` quando il controller restituisce `null` o è `void`;
4. `200 OK`.

Un risultato `null` produce sempre un corpo vuoto. Una `Response` restituita dal controller viene inviata invariata, con il proprio stato.

## Formati

Il formato viene negoziato a partire dall'header `Accept`, tra i formati attivati sotto `ostrel.view.formats`:

| Formato | Media type |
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

- Senza header `Accept`, la risposta è in JSON.
- Quando il client accetta più formati con la stessa qualità, decide l'ordine di `ostrel.view.formats`.
- La risposta porta il media type richiesto dal client, come `text/xml`, oppure quello standard quando il client ha inviato un carattere jolly.
- Quando nessun formato attivo è accettabile, la risposta è un problema `406 Not Acceptable`. Viene inviato prima dell'esecuzione del controller, quindi nulla viene modificato. Le credenziali verificate dal firewall, come `access_control`, vengono prima: un client che non le ha riceve un `401`. `#[IsGranted]` viene verificato più tardi, con il controller, quindi dopo il `406`.
- Un formato fissato dalla rotta, con l'argomento `format`, ha la precedenza.
- Le risposte negoziate portano un header `Vary: Accept`.
- Un controller che non dichiara nulla da serializzare, con un tipo di ritorno `Response`, `void`, `never` o `null`, non viene negoziato: un `DELETE` che risponde `204` accetta qualsiasi header `Accept`.

Una rotta che invia un altro formato, come un'esportazione CSV, restituisce una `Response` e fissa il proprio formato, che determina anche il formato dei suoi errori:

```php
#[Get('/books/export', format: 'csv')]
public function export(): Response
{
    return new Response($csv, 200, ['Content-Type' => 'text/csv']);
}
```

I browser inviano `application/xml` con una qualità più alta di `*/*`: una pagina aperta in un browser riceve XML. Per servire solo JSON:

```yaml
# config/packages/ostrel.yaml
ostrel:
    view:
        formats: [json]
```

Il JSON viene scritto senza fare l'escape delle barre e dei caratteri Unicode: `/books` e `é` restano come sono, invece di `\/books` e `\u00e9`.

I payload delle richieste vengono decodificati da `#[MapRequestPayload]` in base al loro `Content-Type`, in JSON o XML.

Il formato non partecipa al routing: due rotte sullo stesso percorso, come una pagina HTML e una rotta dell'API, non possono essere distinte dall'header `Accept`. Risponde la prima dichiarata. Servi l'API sotto un percorso proprio, come `/api` o un [prefisso di versione](versioning.md).

## DTO di output

Un'entità non viene mai serializzata direttamente: la risposta contiene ciò che dichiara un DTO[^dto] di output, e nient'altro. Ci sono due modi per costruirlo.

Costruirlo nel controller:

```php
#[Get('/books/{id}')]
public function show(Book $book): BookView
{
    return BookView::from($book);
}
```

Oppure restituire l'entità e dichiarare il DTO con l'opzione `map` di `#[Serialize]`. L'[ObjectMapper][object-mapper] di Symfony copia allora le proprietà con lo stesso nome:

```php
use Symfony\Component\HttpKernel\Attribute\Serialize;

#[Get('/books/{id}')]
#[Serialize(map: BookView::class)]
public function show(Book $book): Book
{
    return $book;
}
```

Su una [collezione](collections.md), `map` si applica a ogni elemento.

### La protezione delle entità

Serializzare un'entità Doctrine su una rotta Ostrel fallisce sempre, in ogni ambiente:

```
The Doctrine entity "App\Entity\Book" cannot be serialized by an Ostrel route. Return an output DTO, or declare one with #[Serialize(map: ...)].
```

La protezione trova anche un'entità annidata in un DTO. Si applica solo alle risposte delle rotte Ostrel: gli altri usi del Serializer nella tua applicazione non sono interessati. Le risposte in streaming (`stream: true`) non vengono verificate.

## Opzioni di `#[Serialize]`

L'attributo `#[Serialize]` di Symfony resta disponibile sul controller di una rotta Ostrel, per ciò che Ostrel non imposta:

```php
#[Get('/books/{id}')]
#[Serialize(headers: ['Cache-Control' => 'max-age=60'], context: ['groups' => ['public']])]
public function show(Book $book): BookView
```

Ostrel lo legge e ne mantiene le opzioni `headers`, `context`, `map` e `stream`. Un `json_encode_options` indicato nel `context` sostituisce le opzioni JSON di Ostrel.

## Senza il livello di vista

`ostrel.view.enabled: false` disattiva queste regole: i controller restituiscono allora la propria `Response`. L'argomento `status` e `#[GetList]` richiedono il livello di vista, quindi usarli è un errore alla compilazione del container. Vedi [Configurazione](../configuration.md).

La progettazione è descritta nell'[ADR 0009](../../adr/0009-view-layer.md).

[^dto]: Data Transfer Object: un oggetto semplice che trasporta dati tra HTTP e l'applicazione.

[object-mapper]: https://symfony.com/doc/current/object_mapper.html
