---
title: Ostrel
description: Framework de API leve e explícito construído sobre o Symfony.
template: splash
# The title alone, instead of "Ostrel | Ostrel"
head:
  - tag: title
    content: Ostrel
hero:
  tagline: Um framework de API leve construído sobre o Symfony. Seus controllers continuam explícitos, e o Ostrel fornece as ferramentas ao redor deles.
  image:
    light: ../assets/falcon.svg
    dark: ../assets/falcon-dark.svg
    alt: ""
  actions:
    - text: Começar
      link: getting-started/
      icon: right-arrow
    - text: Ver no GitHub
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

- **Explícito:** o controller é o verdadeiro ponto de entrada de cada requisição, sem camada oculta.
- **Código gerado que pertence a você:** um único comando escreve a API de uma entidade, em PHP simples.
- **DTO primeiro:** as entidades nunca são expostas diretamente.
- **Completo:** problem details, paginação, filtros, ordenação, atualizações parciais e OpenAPI.

Novo no Ostrel? [Instale-o e crie uma primeira API](getting-started.md).
