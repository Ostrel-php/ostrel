---
title: Primeros pasos
description: Instala Ostrel y crea una primera API.
source_blob: b883c1bb1c90
---

Esta página instala Ostrel en una aplicación Symfony y después genera la API de una entidad Doctrine.

## Requisitos

- PHP 8.4.28 o superior en la rama 8.4, 8.5.13 o superior en la rama 8.5, o PHP 8.6
- Symfony 8.2
- Doctrine ORM 3.7 o superior, solo para generar una API CRUD y para usar el bridge de Doctrine

## Instalación

Ostrel tiene su propio repositorio de recipes de [Symfony Flex][flex]. Decláralo una vez en el `composer.json` de tu aplicación:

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

Después instala el paquete:

```bash
composer require ostrel-php/ostrel
```

La recipe registra el bundle y crea `config/packages/ostrel.yaml` y `config/routes/ostrel.yaml`.

### Sin Flex

Registra `Ostrel\OstrelBundle` en `config/bundles.php` e importa las rutas declaradas en los DTO[^dto]:

```yaml
# config/routes/ostrel.yaml
ostrel_dto_routes:
    resource: ostrel.dto_routes
```

## Una primera API

Instala Doctrine y MakerBundle, y después crea una entidad:

```bash
composer require symfony/orm-pack
composer require --dev symfony/maker-bundle

php bin/console make:entity Book
```

Genera su API:

```bash
php bin/console ostrel:make:crud Book --path=/books
```

El comando crea un controlador, los DTO y el filtro de la lista:

| Archivo | Función |
|---|---|
| `src/Controller/BookController.php` | Las seis operaciones |
| `src/Dto/Book/CreateBook.php`, `ReplaceBook.php`, `UpdateBook.php` | Lo que envían los clientes |
| `src/Dto/Book/BookView.php` | Lo que reciben los clientes |
| `src/Filter/BookFilter.php` | Los filtros de la lista |

Una vez creada la base de datos, la API está lista:

| Petición | Operación |
|---|---|
| `GET /books?sort=-id&page=2` | Listar, con filtros, ordenación y paginación |
| `GET /books/1` | Leer |
| `POST /books` | Crear |
| `PUT /books/1` | Reemplazar |
| `PATCH /books/1` | Modificar algunos campos |
| `DELETE /books/1` | Eliminar |

:::caution
Los DTO generados contienen todas las propiedades de la entidad. Quita las que los clientes no deben leer ni escribir, y protege las rutas: no se genera ningún control de acceso.
:::

El código pertenece a tu aplicación: modifícalo como quieras. Los motivos de esta decisión están en los [documentos de diseño](../architecture.md).

## Siguientes pasos

- [Rutas y controladores](guides/routing.md): escribe las rutas tú mismo.
- [Colecciones](guides/collections.md): paginación, ordenación y filtros.
- [Listas con el bridge](doctrine/lists.md): modifica los filtros de la lista generada.
- [Configuración](configuration.md): todas las opciones del bundle.

[^dto]: Data Transfer Object: un objeto simple que transporta datos entre HTTP y la aplicación.

[flex]: https://symfony.com/doc/current/setup/flex.html
