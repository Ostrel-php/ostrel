---
title: Ostrel
description: Framework de API ligero y explícito construido sobre Symfony.
template: splash
# The title alone, instead of "Ostrel | Ostrel"
head:
  - tag: title
    content: Ostrel
hero:
  tagline: Un framework de API ligero construido sobre Symfony. Tus controladores siguen siendo explícitos, y Ostrel proporciona las herramientas a su alrededor.
  image:
    light: ../assets/falcon.svg
    dark: ../assets/falcon-dark.svg
    alt: ""
  actions:
    - text: Empezar
      link: getting-started/
      icon: right-arrow
    - text: Ver en GitHub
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

- **Explícito:** el controlador es el verdadero punto de entrada de cada petición, sin ninguna capa oculta.
- **Código generado que te pertenece:** un solo comando escribe la API de una entidad, en PHP simple.
- **DTO primero:** las entidades nunca se exponen directamente.
- **Completo:** problem details, paginación, filtros, ordenación, actualizaciones parciales y OpenAPI.

¿Es tu primera vez con Ostrel? [Instálalo y crea una primera API](getting-started.md).
