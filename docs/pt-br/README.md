<!-- source_blob: 10edbaa325ef -->
<h1 align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="../assets/logo-dark.svg">
    <img src="../assets/logo.svg" alt="Ostrel" width="480">
  </picture>
</h1>

[English][en] | [Français][fr] | [Español][es] | [Italiano][it] | [Deutsch][de] | **Português (Brasil)**

Ostrel é um framework de API leve construído sobre o [Symfony][symfony]. Ele fica entre o [FOSRestBundle][fosrest] e o [API Platform][apiplatform]: seus controllers continuam explícitos e escritos à mão, e o Ostrel fornece as ferramentas ao redor deles.

> **Status:** o Ostrel está em suas versões 0.x. Ele já pode ser usado, mas sua API pode mudar entre duas versões menores: leia o [changelog][changelog] antes de atualizar.

## Por que Ostrel?

- **Explícito:** o controller é o verdadeiro ponto de entrada de cada requisição. Nenhuma camada oculta entre a requisição HTTP e o seu código.
- **Geração de código em vez de mágica em tempo de execução:** os comandos de scaffolding geram PHP simples e legível, que pertence a você.
- **DTO[^dto] primeiro:** as entidades nunca são expostas diretamente.
- **Construído sobre o Symfony:** o Ostrel reutiliza os componentes do Symfony e só adiciona o que falta.
- **PHP moderno:** escrito para o PHP 8.4, com o mesmo comportamento no PHP 8.5 e 8.6.
- **Independente do runtime:** funciona com [FrankenPHP][frankenphp] (incluindo o modo worker) e com php-fpm + nginx.

## Funcionalidades

- Atributos por verbo HTTP (`#[Get]`, `#[GetList]`, `#[Post]`, `#[Put]`, `#[Patch]`, `#[Delete]`) ao lado do `#[Route]` do Symfony
- Rotas declaradas nos DTOs de entrada, cada uma tratada por um handler explícito
- Serialização automática dos objetos retornados, em JSON ou XML conforme o cabeçalho `Accept`
- Respostas de erro conforme a [RFC 9457][rfc9457] (Problem Details)
- Paginação, filtragem e ordenação de coleções
- Atualizações parciais com `PATCH`, em que um campo ausente é diferente de `null`
- Documento [OpenAPI 3.1][openapi] gerado a partir do seu código
- Comandos maker para controllers, DTOs, filtros, handlers e APIs CRUD completas
- Painel no Web Profiler
- Bridge Doctrine opcional: filtros, ordenação e paginação de um `QueryBuilder`

## Uma prévia

```php
#[Route('/books')]
final readonly class BookController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ObjectMapperInterface $objectMapper,
    ) {
    }

    #[Get('/{id:book}')]
    public function show(Book $book): BookView
    {
        return $this->objectMapper->map($book, BookView::class);
    }

    #[Post('', status: 201)]
    public function create(#[MapRequestPayload] CreateBook $input): BookView
    {
        $book = $this->objectMapper->map($input, Book::class);
        $this->entityManager->persist($book);
        $this->entityManager->flush();

        return $this->objectMapper->map($book, BookView::class);
    }
}
```

## Requisitos

- PHP 8.4.28 ou superior no ramo 8.4, 8.5.13 ou superior no ramo 8.5, ou PHP 8.6
- Symfony 8.2
- Doctrine ORM 3.7 ou superior, apenas para o bridge Doctrine e o `ostrel:make:crud`

## Instalação

Instale o Ostrel com o [Symfony Flex][flex]: declare uma única vez o repositório de recipes do Ostrel no `composer.json` da sua aplicação e, em seguida, instale o pacote.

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

```bash
composer require ostrel-php/ostrel
```

A recipe registra o bundle, cria `config/packages/ostrel.yaml` com a configuração padrão e importa as rotas declaradas nos DTOs. O Ostrel tem seu próprio repositório de recipes porque as recipes contribuídas do Symfony só aceitam pacotes com licença MIT ou BSD.

Sem o Flex, registre `Ostrel\OstrelBundle` em `config/bundles.php` e importe as rotas declaradas nos DTOs:

```yaml
# config/routes/ostrel.yaml
ostrel_dto_routes:
    resource: ostrel.dto_routes
```

### Configuração

Todas as funcionalidades vêm ativadas por padrão. A camada de visão, as respostas de erro e a geração do OpenAPI podem ser desativadas separadamente:

```yaml
# config/packages/ostrel.yaml
ostrel:
    errors: false
```

`bin/console config:dump-reference ostrel` lista todas as opções com o seu valor padrão.

## Início rápido

Gere a API de uma entidade Doctrine:

```bash
composer require symfony/orm-pack
composer require --dev symfony/maker-bundle

php bin/console make:entity Book
php bin/console ostrel:make:crud Book --path=/books
```

Depois de criar o banco de dados, `/books` permite listar, ler, criar, substituir, modificar parcialmente e excluir. O código gerado pertence a você: remova dos DTOs as propriedades que os clientes não devem ler nem escrever e proteja as rotas.

| Comando | Finalidade |
|---|---|
| `ostrel:make:crud` | API completa de uma entidade Doctrine |
| `ostrel:make:controller` | Controller com uma rota do Ostrel |
| `ostrel:make:dto` | DTO de entrada ou de saída |
| `ostrel:make:filter` | Filtro de uma coleção |
| `ostrel:make:handler` | Handler de uma rota declarada em um DTO |
| `ostrel:openapi:dump` | Documento OpenAPI, em JSON ou YAML |

### Listas com Doctrine

Com o DoctrineBundle, dois serviços transformam em uma consulta o filtro, a ordenação e a página pedidos pelo cliente:

```php
final readonly class BookFilter
{
    public function __construct(
        #[FilterBy(FilterOperator::Contains)]
        public ?string $title = null,
        public ?int $year = null,
    ) {
    }
}

#[GetList('/books', sortable: ['title', 'year'], defaultSort: 'title')]
public function list(Pagination $pagination, Sort $sort, #[MapFilter] BookFilter $filter = new BookFilter()): Page
{
    $query = $this->books->createQueryBuilder('b');
    $this->queryFilter->apply($query, $filter);

    return $this->queryPaginator->paginate($query, $pagination, $sort, BookView::class);
}
```

`GET /books?title=dune&sort=-year&page=2` funciona então como esperado. Nada é aplicado implicitamente: a consulta continua sendo sua, com seus próprios joins e condições.

## Documentação

Os guias e a referência de configuração estão no [site de documentação][site].

Os documentos de design estão disponíveis apenas em inglês.

- [Arquitetura][architecture]
- [Roadmap][roadmap]
- [Changelog][changelog]
- [Architecture Decision Records][adr]

## Licença

O Ostrel é distribuído sob a [Mozilla Public License 2.0][license] (MPL-2.0).

[^dto]: Data Transfer Object: um objeto simples que transporta dados entre o HTTP e a aplicação.

[en]: ../../README.md
[fr]: ../fr/README.md
[es]: ../es/README.md
[it]: ../it/README.md
[de]: ../de/README.md
[symfony]: https://symfony.com/
[fosrest]: https://github.com/FriendsOfSymfony/FOSRestBundle
[apiplatform]: https://api-platform.com/
[frankenphp]: https://frankenphp.dev/
[rfc9457]: https://www.rfc-editor.org/rfc/rfc9457
[openapi]: https://spec.openapis.org/oas/v3.1.2.html
[flex]: https://symfony.com/doc/current/setup/flex.html
[site]: https://ostrel-php.github.io/ostrel/
[architecture]: ../architecture.md
[roadmap]: ../roadmap.md
[adr]: ../adr/
[changelog]: ../../CHANGELOG.md
[license]: ../../LICENSE
