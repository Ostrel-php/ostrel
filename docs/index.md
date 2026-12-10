---
title: Ostrel
description: Lightweight and explicit API framework built on Symfony.
template: splash
# The title alone, instead of "Ostrel | Ostrel"
head:
  - tag: title
    content: Ostrel
hero:
  tagline: A lightweight API framework built on Symfony. Your controllers stay explicit, Ostrel provides the tooling around them.
  image:
    light: ./assets/falcon.svg
    dark: ./assets/falcon-dark.svg
    alt: ""
  actions:
    - text: Get started
      link: getting-started/
      icon: right-arrow
    - text: View on GitHub
      link: https://github.com/Ostrel-php/ostrel
      icon: external
      variant: minimal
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

- **Explicit:** the controller is the real entry point of every request, without a hidden layer.
- **Generated code that you own:** one command writes the API of an entity, in plain PHP.
- **DTO first:** entities are never exposed directly.
- **Complete:** problem details, pagination, filters, sorting, partial updates and OpenAPI.

New to Ostrel? [Install it and create a first API](getting-started.md).
