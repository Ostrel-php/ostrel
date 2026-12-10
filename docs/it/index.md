---
title: Ostrel
description: Framework per API leggero ed esplicito basato su Symfony.
template: splash
# The title alone, instead of "Ostrel | Ostrel"
head:
  - tag: title
    content: Ostrel
hero:
  tagline: Un framework per API leggero basato su Symfony. I tuoi controller restano espliciti, Ostrel fornisce gli strumenti che li circondano.
  image:
    light: ../assets/falcon.svg
    dark: ../assets/falcon-dark.svg
    alt: ""
  actions:
    - text: Inizia
      link: getting-started/
      icon: right-arrow
    - text: Vedi su GitHub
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

- **Esplicito:** il controller è il vero punto di ingresso di ogni richiesta, senza strati nascosti.
- **Codice generato che ti appartiene:** un solo comando scrive l'API di un'entità, in PHP semplice.
- **DTO prima di tutto:** le entità non vengono mai esposte direttamente.
- **Completo:** problem details, paginazione, filtri, ordinamento, aggiornamenti parziali e OpenAPI.

Nuovo su Ostrel? [Installalo e crea una prima API](getting-started.md).
