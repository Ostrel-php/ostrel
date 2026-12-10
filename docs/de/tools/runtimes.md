---
title: Laufzeitumgebungen und Worker-Modus
description: Ostrel mit php-fpm oder FrankenPHP betreiben, einschließlich Worker-Modus.
source_blob: 0ef766b2090c
---

Ostrel läuft auf den üblichen Symfony-Laufzeitumgebungen, ohne dass etwas konfiguriert werden muss:

- php-fpm hinter nginx oder einem beliebigen anderen Webserver;
- [FrankenPHP][frankenphp] im klassischen Modus;
- FrankenPHP im [Worker-Modus][worker], in dem die Anwendung zwischen den Anfragen im Speicher bleibt.

Jede Laufzeitumgebung wird bei jeder Änderung getestet, mit PHP 8.4, 8.5 und 8.6.

## Worker-Modus

Im Worker-Modus bootet der Kernel einmal und verarbeitet viele Anfragen: kein Bootstrap-Aufwand pro Anfrage, aber ein von einer Anfrage im Speicher gehaltener Wert kann für die nächste sichtbar sein. Symfony Runtime erkennt den Worker-Modus selbstständig. Mit dem offiziellen FrankenPHP-Image startest du den Worker mit:

```bash
FRANKENPHP_CONFIG="worker ./public/index.php"
```

Symfony setzt die mit `kernel.reset` getaggten Services zwischen zwei Anfragen zurück.

### Was Ostrel garantiert

Ostrel behält nichts von einer Anfrage zur nächsten: Ausgehandeltes Format, Statuscode, Korrelationsbezeichner, Paginierungslinks, Sortierreihenfolge, Geltungsbereich der Fehlerbehandlung und Profiler-Daten gehören jeweils zu ihrer Anfrage. Das wird durch drei Prüfungen sichergestellt:

- Szenarien, die aufeinanderfolgende Anfragen an denselben Kernel senden und prüfen, dass keine etwas von der vorherigen erbt;
- ein Test, der jeden Ostrel-Service untersucht: Eine veränderliche Eigenschaft ist nur in einem Service erlaubt, der zwischen den Anfragen zurückgesetzt wird;
- die Sandbox-Anwendung, in der CI im Worker-Modus ausgeliefert, die abwechselnde Anfragen erhält (Fehler und Erfolg, XML und JSON, gefilterte und ungefilterte Listen).

Das OpenAPI-Dokument wird einmal beim Aufwärmen des Caches erstellt und von allen Anfragen gemeinsam genutzt.

### Dein eigener Code

Für deine Services gelten dieselben Regeln:

- halte Services zustandslos: keine Eigenschaft, die während einer Anfrage geschrieben wird;
- ein Service, der einen Wert für eine Anfrage halten muss, implementiert `Symfony\Contracts\Service\ResetInterface` und leert ihn in `reset()`;
- eine statische Eigenschaft darf zwischenspeichern, was sich aus dem Code ableitet, etwa Reflection, nie Daten einer Anfrage.

Controller und Handler sind ebenfalls Services: Schreibe das Ergebnis einer Anfrage in eine lokale Variable, nie in eine Eigenschaft.

Das Design ist in [ADR 0004](../../adr/0004-dual-runtime.md) beschrieben.

[frankenphp]: https://frankenphp.dev/
[worker]: https://frankenphp.dev/docs/worker/
