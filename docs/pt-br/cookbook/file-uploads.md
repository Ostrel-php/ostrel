---
title: Upload de arquivos
description: Receba um arquivo em uma rota Ostrel com MapUploadedFile, valide-o e descreva-o no OpenAPI.
source_blob: af652b5a1e05
---

Um arquivo é enviado como `multipart/form-data`, não como JSON: `#[MapRequestPayload]` não se aplica. O atributo `#[MapUploadedFile]` do Symfony entrega o arquivo ao controller, e o valida.

```bash
composer require symfony/mime
```

`symfony/mime` permite que a restrição `File` verifique o tipo real do conteúdo, não apenas o nome do arquivo.

## A rota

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

- O campo do formulário tem o nome do argumento, `cover`. O argumento `name` de `#[MapUploadedFile]` o altera.
- A resposta é serializada pelo Ostrel, como em qualquer rota: retorne um DTO de saída.
- `getClientOriginalName()` e a extensão vêm do cliente: nunca os use como caminho. Aqui, o nome do arquivo é construído a partir do identificador e do tipo deduzido do conteúdo.

## Validação

Um arquivo que viola uma restrição gera um problema `422`, com uma violação por restrição violada, como para [um payload](../guides/errors.md):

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

- `extensions` verifica a extensão e o tipo do conteúdo: um arquivo de texto renomeado para `cover.png` é recusado.
- Um arquivo ausente gera um problema `422` sem violações. Tipe o argumento como `?UploadedFile $cover = null` para tornar o arquivo opcional.
- O PHP recusa arquivos maiores que as suas configurações `upload_max_filesize` e `post_max_size` antes que o Symfony os veja: o arquivo fica então ausente. Mantenha-as acima do `maxSize` da restrição.

## OpenAPI

O [documento OpenAPI](../guides/openapi.md) descreve a rota com um corpo de requisição `multipart/form-data`: uma propriedade binária por arquivo, obrigatória a menos que o argumento seja opcional, e o problema `422`.

```json
{
    "required": true,
    "content": {
        "multipart/form-data": {
            "schema": {
                "type": "object",
                "properties": {"cover": {"type": "string", "contentMediaType": "application/octet-stream"}},
                "required": ["cover"]
            }
        }
    }
}
```

Os `mimeTypes` de uma restrição `File`, como `new Assert\File(mimeTypes: ['image/png', 'image/jpeg'])`, são informados como o tipo de conteúdo do arquivo no `encoding` do corpo. `extensions` não é descrito.
