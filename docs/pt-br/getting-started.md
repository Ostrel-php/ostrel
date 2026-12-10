---
title: Primeiros passos
description: Instale o Ostrel e crie uma primeira API.
source_blob: b883c1bb1c90
---

Esta página instala o Ostrel em uma aplicação Symfony e, em seguida, gera a API de uma entidade Doctrine.

## Requisitos

- PHP 8.4.28 ou superior no ramo 8.4, 8.5.13 ou superior no ramo 8.5, ou PHP 8.6
- Symfony 8.2
- Doctrine ORM 3.7 ou superior, apenas para gerar uma API CRUD e para usar o bridge Doctrine

## Instalação

O Ostrel tem seu próprio repositório de recipes do [Symfony Flex][flex]. Declare-o uma única vez no `composer.json` da sua aplicação:

```json
{
    "extra": {
        "symfony": {
            "endpoint": [
                "https://api.github.com/repos/Ostrel-php/recipes/contents/index.json",
                "flex://defaults"
            ]
        }
    }
}
```

Em seguida, instale o pacote:

```bash
composer require ostrel-php/ostrel
```

A recipe registra o bundle e cria `config/packages/ostrel.yaml` e `config/routes/ostrel.yaml`.

### Sem o Flex

Registre `Ostrel\OstrelBundle` em `config/bundles.php` e importe as rotas declaradas nos DTOs[^dto]:

```yaml
# config/routes/ostrel.yaml
ostrel_dto_routes:
    resource: ostrel.dto_routes
```

## Uma primeira API

Instale o Doctrine e o MakerBundle e, depois, crie uma entidade:

```bash
composer require symfony/orm-pack
composer require --dev symfony/maker-bundle

php bin/console make:entity Book
```

Gere a API dela:

```bash
php bin/console ostrel:make:crud Book --path=/books
```

O comando cria um controller, os DTOs e o filtro da lista:

| Arquivo | Papel |
|---|---|
| `src/Controller/BookController.php` | As seis operações |
| `src/Dto/Book/CreateBook.php`, `ReplaceBook.php`, `UpdateBook.php` | O que os clientes enviam |
| `src/Dto/Book/BookView.php` | O que os clientes recebem |
| `src/Filter/BookFilter.php` | Os filtros da lista |

Depois de criar o banco de dados, a API está pronta:

| Requisição | Operação |
|---|---|
| `GET /books?sort=-id&page=2` | Listar, com filtro, ordenação e paginação |
| `GET /books/1` | Ler |
| `POST /books` | Criar |
| `PUT /books/1` | Substituir |
| `PATCH /books/1` | Alterar alguns campos |
| `DELETE /books/1` | Excluir |

:::caution
Os DTOs gerados contêm todas as propriedades da entidade. Remova aquelas que os clientes não devem ler nem escrever e proteja as rotas: nenhum controle de acesso é gerado.
:::

O código pertence à sua aplicação: altere-o como quiser. Os motivos dessa escolha estão nos [documentos de design](../architecture.md).

## Próximos passos

- [Rotas e controllers](guides/routing.md): escreva as rotas você mesmo.
- [Coleções](guides/collections.md): paginação, ordenação e filtros.
- [Listas com o bridge](doctrine/lists.md): altere os filtros da lista gerada.
- [Configuração](configuration.md): todas as opções do bundle.

[^dto]: Data Transfer Object: um objeto simples que transporta dados entre o HTTP e a aplicação.

[flex]: https://symfony.com/doc/current/setup/flex.html
