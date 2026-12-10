---
title: Ostrel
description: Leichtgewichtiges und explizites API-Framework auf Basis von Symfony.
template: splash
# The title alone, instead of "Ostrel | Ostrel"
head:
  - tag: title
    content: Ostrel
hero:
  tagline: Ein leichtgewichtiges API-Framework auf Basis von Symfony. Deine Controller bleiben explizit, Ostrel liefert die Werkzeuge drumherum.
  image:
    light: ../assets/falcon.svg
    dark: ../assets/falcon-dark.svg
    alt: ""
  actions:
    - text: Erste Schritte
      link: getting-started/
      icon: right-arrow
    - text: Auf GitHub ansehen
      link: https://github.com/Ostrel-php/ostrel
      icon: external
      variant: minimal
source_blob: a3852dbc8531
---

```php
#[Route('/books')]
final readonly class BookController
{
    #[Get('/{id:book}')]
    public function show(Book $book): BookView
    {
        return $this->objectMapper->map($book, BookView::class);
    }
}
```

- **Explizit:** Der Controller ist der tatsächliche Einstiegspunkt jeder Anfrage, ohne versteckte Schicht.
- **Generierter Code, der dir gehört:** Ein einziger Befehl schreibt die API einer Entität, in einfachem PHP.
- **DTO zuerst:** Entitäten werden nie direkt nach außen gegeben.
- **Vollständig:** Problem Details, Paginierung, Filter, Sortierung, Teilaktualisierungen und OpenAPI.

Neu bei Ostrel? [Installiere es und erstelle eine erste API](getting-started.md).
