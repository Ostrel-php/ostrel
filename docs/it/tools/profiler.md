---
title: Web Profiler
description: Vedere quale regola ha prodotto il formato, lo stato e il problema di una risposta.
source_blob: 96136af2e91d
---

Ostrel prende diverse decisioni tra la rotta e la risposta: il formato, il codice di stato, la pagina, l'ordinamento, il problema. Quando una risposta non è quella attesa, il pannello Ostrel del [profiler di Symfony][profiler] mostra quale regola l'ha prodotta, e cosa ha restituito il controller.

Il pannello compare non appena il profiler è installato, negli ambienti in cui è attivo:

```bash
composer require --dev symfony/profiler-pack
```

Non esiste alcuna opzione Ostrel: il pannello segue `framework.profiler`.

## Aprire il pannello

Un'API non ha pagine HTML in cui mostrare la toolbar. Ogni risposta profilata porta un header `X-Debug-Token-Link` con l'indirizzo del suo profilo:

```bash
curl -si 'https://localhost/books?sort=-year' | grep -i x-debug-token-link
```

Aprilo, poi seleziona il pannello **Ostrel**. Le ultime richieste sono elencate anche in `/_profiler`.

## Cosa mostra

| Sezione | Contenuto |
|---|---|
| Rotta | Il nome, l'attributo e il controller, oppure il DTO e il suo handler. Per `#[GetList]`: paginazione (per numero di pagina o per cursore), dimensione della pagina, campi ordinabili e ordinamento predefinito. La [versione dell'API](../guides/versioning.md) e la sua deprecazione |
| Negoziazione del contenuto | L'header `Accept` ricevuto, i media type attivi, il formato selezionato, e se la rotta lo ha fissato |
| Stato | Il codice di stato e la sua origine: lo `status` della rotta, un `#[Serialize]` esplicito, il `204` di un risultato `null`, il `200` predefinito, una `Response` restituita dal controller, oppure un errore |
| Collezione | La pagina, la dimensione della pagina e il totale, oppure il cursore ricevuto e se esiste una pagina successiva o precedente; l'ordinamento applicato, e il DTO di filtro con i suoi valori |
| Risultato del controller | Il valore restituito dal controller, prima della mappatura, dell'involucro e della serializzazione, con la classe di destinazione di `map` |
| Problema | Il tipo, il titolo, lo stato e l'`instance` del problema, la classe dell'eccezione, e da dove proviene il suo stato: `framework.exceptions`, `#[Problem]`, l'eccezione stessa o il `500` predefinito |

L'`instance` mostrato per un problema è l'identificativo di correlazione ricevuto dal client: usalo per ritrovare il profilo di un errore segnalato da un client durante lo sviluppo.

## Limiti

- Con `map`, il risultato mostrato è l'oggetto sorgente, spesso un'entità, non il DTO di output.
- Un controller che restituisce una `Response` non ha alcun risultato da mostrare: il pannello lo segnala.
- Il risultato può contenere dati sensibili, come l'hash della password di un'entità, scritti nello storage del profiler. Come il resto del profiler, non attivarlo mai in produzione.

La progettazione è descritta nell'[ADR 0016](../../adr/0016-web-profiler-panel.md).

[profiler]: https://symfony.com/doc/current/profiler.html
