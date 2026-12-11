---
title: Envoi de fichiers
description: Recevoir un fichier sur une route Ostrel avec MapUploadedFile, le valider et le décrire dans OpenAPI.
source_blob: c178580451a3
---

Un fichier est envoyé en `multipart/form-data`, pas en JSON : `#[MapRequestPayload]` ne s'applique pas. L'attribut Symfony `#[MapUploadedFile]` transmet le fichier au controller, et le valide.

```bash
composer require symfony/mime
```

`symfony/mime` permet à la contrainte `File` de vérifier le type réel du contenu, et pas seulement le nom du fichier.

## La route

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

- Le champ du formulaire porte le nom de l'argument, `cover`. L'argument `name` de `#[MapUploadedFile]` le change.
- La réponse est sérialisée par Ostrel, comme pour n'importe quelle route : retournez un DTO de sortie.
- `getClientOriginalName()` et l'extension viennent du client : ne les utilisez jamais comme chemin. Ici, le nom du fichier est construit à partir de l'identifiant et du type deviné d'après le contenu.

## Validation

Un fichier qui enfreint une contrainte donne un problème `422`, avec une violation par contrainte enfreinte, comme pour [un payload](../guides/errors.md) :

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

- `extensions` vérifie l'extension et le type du contenu : un fichier texte renommé `cover.png` est refusé.
- Un fichier absent donne un problème `422` sans violations. Typez l'argument `?UploadedFile $cover = null` pour rendre le fichier facultatif.
- PHP refuse les fichiers plus gros que ses réglages `upload_max_filesize` et `post_max_size` avant que Symfony ne les voie : le fichier est alors absent. Gardez-les au-dessus du `maxSize` de la contrainte.

## OpenAPI

Le document OpenAPI ne décrit pas encore le fichier envoyé. Ajoutez le corps de la requête, et la réponse `422`, avec un [processor](../guides/openapi.md#processors) :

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
