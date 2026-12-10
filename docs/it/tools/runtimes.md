---
title: Runtime e modalità worker
description: Eseguire Ostrel su php-fpm o FrankenPHP, inclusa la modalità worker.
source_blob: 0ef766b2090c
---

Ostrel funziona sui runtime Symfony abituali, senza nulla da configurare:

- php-fpm dietro nginx, o qualsiasi altro server web;
- [FrankenPHP][frankenphp], in modalità classica;
- FrankenPHP in [modalità worker][worker], in cui l'applicazione resta in memoria tra una richiesta e l'altra.

Ogni runtime viene testato a ogni modifica, con PHP 8.4, 8.5 e 8.6.

## Modalità worker

In modalità worker, il kernel si avvia una sola volta e gestisce molte richieste: nessun costo di avvio per richiesta, ma un valore mantenuto in memoria da una richiesta può essere visto dalla successiva. Symfony Runtime rileva da sé la modalità worker. Con l'immagine ufficiale di FrankenPHP, avvia il worker con:

```bash
FRANKENPHP_CONFIG="worker ./public/index.php"
```

Symfony reimposta i servizi con il tag `kernel.reset` tra due richieste.

### Cosa garantisce Ostrel

Ostrel non conserva nulla da una richiesta all'altra: formato negoziato, codice di stato, identificativo di correlazione, link di paginazione, ordinamento, ambito degli errori e dati del profiler appartengono tutti alla propria richiesta. Questo è garantito da tre verifiche:

- scenari che inviano richieste successive allo stesso kernel, e verificano che nessuna erediti dalla precedente;
- un test che ispeziona ogni servizio Ostrel: una proprietà che può cambiare è ammessa solo in un servizio reimpostato tra le richieste;
- l'applicazione sandbox, servita in modalità worker nella CI, che riceve richieste alternate (errore e successo, XML e JSON, liste filtrate e non filtrate).

Il documento OpenAPI viene costruito una sola volta, durante il warmup della cache, e condiviso da tutte le richieste.

### Il tuo codice

Le stesse regole si applicano ai tuoi servizi:

- mantieni i servizi senza stato: nessuna proprietà scritta durante una richiesta;
- un servizio che deve conservare un valore per una richiesta implementa `Symfony\Contracts\Service\ResetInterface`, e lo svuota in `reset()`;
- una proprietà statica può mettere in cache ciò che deriva dal codice, come la reflection, mai i dati di una richiesta.

Anche i controller e gli handler sono servizi: scrivi il risultato di una richiesta in una variabile locale, mai in una proprietà.

La progettazione è descritta nell'[ADR 0004](../../adr/0004-dual-runtime.md).

[frankenphp]: https://frankenphp.dev/
[worker]: https://frankenphp.dev/docs/worker/
