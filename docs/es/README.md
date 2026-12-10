<!-- source_blob: 10edbaa325ef -->
<h1 align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="../assets/logo-dark.svg">
    <img src="../assets/logo.svg" alt="Ostrel" width="480">
  </picture>
</h1>

[English][en] | [Français][fr] | **Español** | [Italiano][it] | [Deutsch][de] | [Português (Brasil)][pt-br]

Ostrel es un framework de API ligero construido sobre [Symfony][symfony]. Se sitúa entre [FOSRestBundle][fosrest] y [API Platform][apiplatform]: tus controladores siguen siendo explícitos y escritos a mano, y Ostrel proporciona las herramientas a su alrededor.

> **Estado:** Ostrel está en sus versiones 0.x. Se puede usar, pero su API puede cambiar entre dos versiones menores: lee el [changelog][changelog] antes de actualizar.

## ¿Por qué Ostrel?

- **Explícito:** el controlador es el verdadero punto de entrada de cada petición. No hay ninguna capa oculta entre la petición HTTP y tu código.
- **Generación de código en lugar de magia en tiempo de ejecución:** los comandos de scaffolding generan PHP simple y legible, que te pertenece.
- **DTO[^dto] primero:** las entidades nunca se exponen directamente.
- **Construido sobre Symfony:** Ostrel reutiliza los componentes de Symfony y solo añade lo que falta.
- **PHP moderno:** escrito para PHP 8.4, con el mismo comportamiento en PHP 8.5 y 8.6.
- **Independiente del runtime:** funciona con [FrankenPHP][frankenphp] (incluido el modo worker) y con php-fpm + nginx.

## Funcionalidades

- Atributos por verbo HTTP (`#[Get]`, `#[GetList]`, `#[Post]`, `#[Put]`, `#[Patch]`, `#[Delete]`) junto al `#[Route]` de Symfony
- Rutas declaradas en los DTO de entrada, cada una gestionada por un handler explícito
- Serialización automática de los objetos devueltos, en JSON o XML según la cabecera `Accept`
- Respuestas de error conformes a la [RFC 9457][rfc9457] (Problem Details)
- Paginación, filtrado y ordenación de colecciones
- Actualizaciones parciales con `PATCH`, donde un campo ausente es distinto de `null`
- Documento [OpenAPI 3.1][openapi] generado a partir de tu código
- Comandos maker para controladores, DTO, filtros, handlers y API CRUD completas
- Panel en el Web Profiler
- Bridge de Doctrine opcional: filtros, ordenación y paginación de un `QueryBuilder`

## Un vistazo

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

- PHP 8.4.28 o superior en la rama 8.4, 8.5.13 o superior en la rama 8.5, o PHP 8.6
- Symfony 8.2
- Doctrine ORM 3.7 o superior, solo para el bridge de Doctrine y `ostrel:make:crud`

## Instalación

Instala Ostrel con [Symfony Flex][flex]: declara una vez el repositorio de recipes de Ostrel en el `composer.json` de tu aplicación y después instala el paquete.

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

La recipe registra el bundle, crea `config/packages/ostrel.yaml` con la configuración por defecto e importa las rutas declaradas en los DTO. Ostrel tiene su propio repositorio de recipes porque las recipes contribuidas de Symfony solo aceptan paquetes con licencia MIT o BSD.

Sin Flex, registra `Ostrel\OstrelBundle` en `config/bundles.php` e importa las rutas declaradas en los DTO:

```yaml
# config/routes/ostrel.yaml
ostrel_dto_routes:
    resource: ostrel.dto_routes
```

### Configuración

Todas las funcionalidades están activadas por defecto. La capa de vista, las respuestas de error y la generación de OpenAPI se pueden desactivar por separado:

```yaml
# config/packages/ostrel.yaml
ostrel:
    errors: false
```

`bin/console config:dump-reference ostrel` muestra todas las opciones con su valor por defecto.

## Inicio rápido

Genera la API de una entidad Doctrine:

```bash
composer require symfony/orm-pack
composer require --dev symfony/maker-bundle

php bin/console make:entity Book
php bin/console ostrel:make:crud Book --path=/books
```

Una vez creada la base de datos, `/books` permite listar, leer, crear, reemplazar, modificar parcialmente y eliminar. El código generado te pertenece: quita de los DTO las propiedades que los clientes no deben leer ni escribir, y protege las rutas.

| Comando | Función |
|---|---|
| `ostrel:make:crud` | API completa de una entidad Doctrine |
| `ostrel:make:controller` | Controlador con una ruta de Ostrel |
| `ostrel:make:dto` | DTO de entrada o de salida |
| `ostrel:make:filter` | Filtro de una colección |
| `ostrel:make:handler` | Handler de una ruta declarada en un DTO |
| `ostrel:openapi:dump` | Documento OpenAPI, en JSON o YAML |

### Listas con Doctrine

Con DoctrineBundle, dos servicios convierten en una consulta el filtro, el orden y la página que pide el cliente:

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

`GET /books?title=dune&sort=-year&page=2` funciona entonces como se espera. Nada se aplica de forma implícita: la consulta sigue siendo tuya, con sus propios joins y condiciones.

## Documentación

Las guías y la referencia de configuración están en el [sitio de documentación][site].

Los documentos de diseño solo están disponibles en inglés.

- [Arquitectura][architecture]
- [Hoja de ruta][roadmap]
- [Changelog][changelog]
- [Architecture Decision Records][adr]

## Licencia

Ostrel se distribuye bajo la [Mozilla Public License 2.0][license] (MPL-2.0).

[^dto]: Data Transfer Object: un objeto simple que transporta datos entre HTTP y la aplicación.

[en]: ../../README.md
[fr]: ../fr/README.md
[it]: ../it/README.md
[de]: ../de/README.md
[pt-br]: ../pt-br/README.md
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
