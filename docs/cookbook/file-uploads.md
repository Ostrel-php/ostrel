---
title: File uploads
description: Receive a file on an Ostrel route with MapUploadedFile, validate it and describe it in OpenAPI.
---

A file is sent as `multipart/form-data`, not as JSON: `#[MapRequestPayload]` does not apply. The Symfony `#[MapUploadedFile]` attribute gives the file to the controller, and validates it.

```bash
composer require symfony/mime
```

`symfony/mime` lets the `File` constraint check the real type of the content, not only the name of the file.

## The route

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

- The form field has the name of the argument, `cover`. The `name` argument of `#[MapUploadedFile]` changes it.
- The response is serialized by Ostrel, as for any route: return an output DTO.
- `getClientOriginalName()` and the extension come from the client: never use them as a path. Here the file name is built from the identifier and the type guessed from the content.

## Validation

A file that breaks a constraint gives a `422` problem, with a violation per broken constraint, as for [a payload](../guides/errors.md):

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

- `extensions` checks the extension and the type of the content: a text file renamed `cover.png` is refused.
- A missing file gives a `422` problem without violations. Type the argument `?UploadedFile $cover = null` to make the file optional.
- PHP refuses files larger than its `upload_max_filesize` and `post_max_size` settings before Symfony sees them: the file is then missing. Keep them above the `maxSize` of the constraint.

## OpenAPI

The OpenAPI document does not describe the uploaded file yet. Add the request body, and the `422` response, with a [processor](../guides/openapi.md#processors):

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
