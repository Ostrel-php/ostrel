---
title: Web Profiler
description: Sehen, welche Regel Format, Status und Problem einer Antwort bestimmt hat.
source_blob: 96136af2e91d
---

Ostrel trifft zwischen der Route und der Antwort mehrere Entscheidungen: das Format, den Statuscode, die Seite, die Sortierreihenfolge, das Problem. Entspricht eine Antwort nicht der erwarteten, zeigt das Ostrel-Panel des [Symfony Profilers][profiler], welche Regel sie bestimmt hat und was der Controller zurückgegeben hat.

Das Panel erscheint, sobald der Profiler installiert ist, in den Umgebungen, in denen er aktiviert ist:

```bash
composer require --dev symfony/profiler-pack
```

Es gibt keine Ostrel-Option: Das Panel folgt `framework.profiler`.

## Das Panel öffnen

Eine API hat keine HTML-Seite, auf der die Toolbar angezeigt werden könnte. Jede profilierte Antwort trägt einen `X-Debug-Token-Link`-Header mit der Adresse ihres Profils:

```bash
curl -si 'https://localhost/books?sort=-year' | grep -i x-debug-token-link
```

Öffne sie und wähle dann das Panel **Ostrel**. Die letzten Anfragen sind außerdem unter `/_profiler` aufgelistet.

## Was es anzeigt

| Abschnitt | Inhalt |
|---|---|
| Route | Der Name, das Attribut und der Controller oder das DTO und sein Handler. Bei `#[GetList]`: Paginierung (nach Seitennummer oder per Cursor), Seitengröße, sortierbare Felder und Standardsortierung. Die [API-Version](../guides/versioning.md) und ihre Deprecation |
| Content Negotiation | Der empfangene `Accept`-Header, die aktivierten Medientypen, das gewählte Format und ob die Route es festgelegt hat |
| Status | Der Statuscode und seine Quelle: der `status` der Route, ein explizites `#[Serialize]`, das `204` eines Ergebnisses `null`, das Standard-`200`, eine vom Controller zurückgegebene `Response` oder ein Fehler |
| Collection | Die Seite, die Seitengröße und die Gesamtzahl oder der empfangene Cursor und ob eine nächste oder vorherige Seite existiert; die angewendete Sortierreihenfolge sowie das Filter-DTO mit seinen Werten |
| Ergebnis des Controllers | Der vom Controller zurückgegebene Wert, vor Mapping, Hülle und Serialisierung, mit der Zielklasse von `map` |
| Problem | Typ, Titel, Status und `instance` des Problems, die Klasse der Exception und woher ihr Status stammt: `framework.exceptions`, `#[Problem]`, die Exception selbst oder das Standard-`500` |

Das für ein Problem angezeigte `instance` ist der Korrelationsbezeichner, den der Client erhalten hat: Nutze ihn, um während der Entwicklung das Profil eines von einem Client gemeldeten Fehlers zu finden.

## Grenzen

- Mit `map` ist das angezeigte Ergebnis das Quellobjekt, oft eine Entität, nicht das Ausgabe-DTO.
- Ein Controller, der eine `Response` zurückgibt, hat kein anzuzeigendes Ergebnis: Das Panel weist darauf hin.
- Das Ergebnis kann sensible Daten enthalten, etwa den Passwort-Hash einer Entität, die in den Speicher des Profilers geschrieben werden. Aktiviere es, wie den Rest des Profilers, nie in der Produktion.

Das Design ist in [ADR 0016](../../adr/0016-web-profiler-panel.md) beschrieben.

[profiler]: https://symfony.com/doc/current/profiler.html
