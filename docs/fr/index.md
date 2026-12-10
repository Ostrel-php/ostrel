---
title: Ostrel
description: Framework d'API léger et explicite, construit sur Symfony.
template: splash
# The title alone, instead of "Ostrel | Ostrel"
head:
  - tag: title
    content: Ostrel
hero:
  tagline: Un framework d'API léger construit sur Symfony. Vos controllers restent explicites, Ostrel fournit l'outillage autour.
  image:
    light: ../assets/falcon.svg
    dark: ../assets/falcon-dark.svg
    alt: ""
  actions:
    - text: Démarrer
      link: getting-started/
      icon: right-arrow
    - text: Voir sur GitHub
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

- **Explicite :** le controller est le véritable point d'entrée de chaque requête, sans couche cachée.
- **Du code généré qui vous appartient :** une seule commande écrit l'API d'une entité, en PHP simple.
- **DTO d'abord :** les entités ne sont jamais exposées directement.
- **Complet :** Problem Details, pagination, filtres, tri, mises à jour partielles et OpenAPI.

Vous découvrez Ostrel ? [Installez-le et créez une première API](getting-started.md).
