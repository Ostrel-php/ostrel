---
title: Subida de archivos
description: Recibe un archivo en una ruta de Ostrel con MapUploadedFile, valídalo y descríbelo en OpenAPI.
source_blob: c178580451a3
---

Un archivo se envía como `multipart/form-data`, no como JSON: `#[MapRequestPayload]` no se aplica. El atributo `#[MapUploadedFile]` de Symfony entrega el archivo al controlador, y lo valida.

```bash
composer require symfony/mime
```

`symfony/mime` permite a la restricción `File` comprobar el tipo real del contenido, no solo el nombre del archivo.

## La ruta

```php
namespace App\Controller;

use App\Dto\CoverView;
use Ostrel\Attribute\Post;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpKernel\Attribute\MapUploadedFile;
use Symfony\Component\Validator\Constraints as Assert;

final class CoverController
{
    public function __construct(
        #[Autowire('%kernel.project_dir%/var/covers')]
        private readonly string $coverDirectory,
    ) {
    }

    #[Post('/books/{id}/cover', status: 201)]
    public function upload(
        int $id,
        #[MapUploadedFile([
            new Assert\File(maxSize: '2M', extensions: ['jpg', 'png'], extensionsMessage: 'The cover must be a JPEG or PNG image.'),
        ])]
        UploadedFile $cover,
    ): CoverView {
        $name = \sprintf('%d.%s', $id, $cover->guessExtension());
        $cover->move($this->coverDirectory, $name);

        return new CoverView($name, $cover->getClientOriginalName());
    }
}
```

```bash
curl -F cover=@dune.png https://api.example.com/books/1/cover
```

```json
{"file": "1.png", "originalName": "dune.png"}
```

- El campo del formulario tiene el nombre del argumento, `cover`. El argumento `name` de `#[MapUploadedFile]` lo cambia.
- Ostrel serializa la respuesta, como en cualquier ruta: devuelve un DTO de salida.
- `getClientOriginalName()` y la extensión vienen del cliente: nunca los uses como ruta de archivo. Aquí el nombre del archivo se construye a partir del identificador y del tipo deducido del contenido.

## Validación

Un archivo que incumple una restricción produce un problema `422`, con una violación por cada restricción incumplida, como ocurre con [un payload](../guides/errors.md):

```json
{
    "type": "https://symfony.com/errors/validation",
    "title": "Validation Failed",
    "status": 422,
    "detail": "cover: The file is too large (3 MB). Allowed maximum size is 2 MB.",
    "instance": "urn:uuid:fa6355f2-4e8e-4dad-8901-ec1883c2da02",
    "violations": [
        {
            "propertyPath": "cover",
            "title": "The file is too large (3 MB). Allowed maximum size is 2 MB.",
            "template": "The file is too large ({{ size }} {{ suffix }}). Allowed maximum size is {{ limit }} {{ suffix }}.",
            "parameters": {"{{ file }}": "\"big.png\"", "{{ size }}": "3", "{{ limit }}": "2", "{{ suffix }}": "MB", "{{ name }}": "\"big.png\""},
            "type": "urn:uuid:df8637af-d466-48c6-a59d-e7126250a654"
        }
    ]
}
```

- `extensions` comprueba la extensión y el tipo del contenido: un archivo de texto renombrado como `cover.png` se rechaza.
- Un archivo ausente produce un problema `422` sin violaciones. Tipa el argumento como `?UploadedFile $cover = null` para que el archivo sea opcional.
- PHP rechaza los archivos que superan sus ajustes `upload_max_filesize` y `post_max_size` antes de que Symfony los vea: el archivo se considera entonces ausente. Mantenlos por encima del `maxSize` de la restricción.

## OpenAPI

El documento OpenAPI todavía no describe el archivo subido. Añade el cuerpo de la petición, y la respuesta `422`, con un [procesador](../guides/openapi.md#procesadores):

```php
namespace App\OpenApi;

use Ostrel\OpenApi\OpenApiProcessorInterface;

final class CoverUploadProcessor implements OpenApiProcessorInterface
{
    public function process(array $document): array
    {
        $document['paths']['/books/{id}/cover']['post']['requestBody'] = [
            'required' => true,
            'content' => ['multipart/form-data' => [
                'schema' => ['type' => 'object', 'properties' => ['cover' => ['type' => 'string']], 'required' => ['cover']],
                'encoding' => ['cover' => ['contentType' => 'image/png, image/jpeg']],
            ]],
        ];
        $document['paths']['/books/{id}/cover']['post']['responses']['422'] = [
            'description' => 'Unprocessable Content',
            'content' => ['application/problem+json' => ['schema' => ['$ref' => '#/components/schemas/Problem']]],
        ];

        return $document;
    }
}
```
