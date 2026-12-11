---
title: Datei-Uploads
description: Eine Datei auf einer Ostrel-Route mit MapUploadedFile empfangen, validieren und in OpenAPI beschreiben.
source_blob: c178580451a3
---

Eine Datei wird als `multipart/form-data` gesendet, nicht als JSON: `#[MapRequestPayload]` greift hier nicht. Das Symfony-Attribut `#[MapUploadedFile]` übergibt die Datei an den Controller und validiert sie.

```bash
composer require symfony/mime
```

Mit `symfony/mime` prüft der Constraint `File` den tatsächlichen Typ des Inhalts, nicht nur den Namen der Datei.

## Die Route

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

- Das Formularfeld trägt den Namen des Arguments, `cover`. Das Argument `name` von `#[MapUploadedFile]` ändert ihn.
- Die Antwort wird von Ostrel serialisiert, wie bei jeder Route: Gib ein Ausgabe-DTO zurück.
- `getClientOriginalName()` und die Endung stammen vom Client: Verwende sie nie als Pfad. Hier wird der Dateiname aus dem Bezeichner und dem anhand des Inhalts ermittelten Typ gebildet.

## Validierung

Eine Datei, die gegen einen Constraint verstößt, ergibt ein `422`-Problem, mit einer Violation pro verletztem Constraint, wie bei [einer Payload](../guides/errors.md):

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

- `extensions` prüft die Endung und den Typ des Inhalts: Eine in `cover.png` umbenannte Textdatei wird abgelehnt.
- Eine fehlende Datei ergibt ein `422`-Problem ohne Violations. Typisiere das Argument als `?UploadedFile $cover = null`, um die Datei optional zu machen.
- PHP lehnt Dateien, die größer als seine Einstellungen `upload_max_filesize` und `post_max_size` sind, ab, bevor Symfony sie sieht: Die Datei fehlt dann. Halte diese Werte über dem `maxSize` des Constraints.

## OpenAPI

Das OpenAPI-Dokument beschreibt die hochgeladene Datei noch nicht. Ergänze den Request-Body und die `422`-Antwort mit einem [Prozessor](../guides/openapi.md#prozessoren):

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
