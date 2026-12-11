---
title: Upload di file
description: Ricevere un file su una rotta Ostrel con MapUploadedFile, validarlo e descriverlo in OpenAPI.
source_blob: c178580451a3
---

Un file viene inviato come `multipart/form-data`, non come JSON: `#[MapRequestPayload]` non si applica. L'attributo `#[MapUploadedFile]` di Symfony fornisce il file al controller, e lo valida.

```bash
composer require symfony/mime
```

`symfony/mime` permette al vincolo `File` di verificare il tipo reale del contenuto, non solo il nome del file.

## La rotta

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

- Il campo del form ha il nome dell'argomento, `cover`. L'argomento `name` di `#[MapUploadedFile]` lo cambia.
- La risposta viene serializzata da Ostrel, come per qualsiasi rotta: restituisci un DTO di output.
- `getClientOriginalName()` e l'estensione provengono dal client: non usarli mai come percorso. Qui il nome del file è costruito a partire dall'identificativo e dal tipo dedotto dal contenuto.

## Validazione

Un file che viola un vincolo produce un problema `422`, con una violazione per ogni vincolo violato, come per [un payload](../guides/errors.md):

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

- `extensions` verifica l'estensione e il tipo del contenuto: un file di testo rinominato `cover.png` viene rifiutato.
- Un file mancante produce un problema `422` senza violazioni. Tipizza l'argomento come `?UploadedFile $cover = null` per rendere il file facoltativo.
- PHP rifiuta i file più grandi delle sue impostazioni `upload_max_filesize` e `post_max_size` prima che Symfony li veda: il file risulta quindi mancante. Mantienile al di sopra del `maxSize` del vincolo.

## OpenAPI

Il documento OpenAPI non descrive ancora il file caricato. Aggiungi il corpo della richiesta, e la risposta `422`, con un [processor](../guides/openapi.md#processor):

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
