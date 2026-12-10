---
title: Rotte sui DTO
description: Dichiarare una rotta sul DTO che accetta, gestita da una classe invocabile.
source_blob: 43a19ecafb30
---

Una rotta può essere dichiarata sul DTO[^dto] di input che accetta, invece che su un controller. Il DTO mostra così tutto il suo contratto HTTP in un unico punto: percorso, metodo e payload.

```php
namespace App\Dto\Book;

use App\Handler\RenameBookHandler;
use Ostrel\Attribute\Put;
use Symfony\Component\Validator\Constraints as Assert;

#[Put('/books/{id}/title', name: 'book_rename', handler: RenameBookHandler::class)]
final readonly class RenameBook
{
    public function __construct(
        #[Assert\NotBlank]
        public string $title,
    ) {
    }
}
```

L'argomento `handler` indica la classe che gestisce la rotta. È un servizio invocabile, scritto come un controller:

```php
namespace App\Handler;

use App\Dto\Book\BookView;
use App\Dto\Book\RenameBook;
use App\Exception\BookNotFound;
use App\Repository\BookRepository;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;

final readonly class RenameBookHandler
{
    public function __construct(private BookRepository $books)
    {
    }

    public function __invoke(int $id, #[MapRequestPayload] RenameBook $input): BookView
    {
        $book = $this->books->find($id) ?? throw new BookNotFound($id);
        $book->rename($input->title);

        return BookView::from($book);
    }
}
```

L'handler è il controller della rotta: `debug:router` lo mostra, e può essere sottoposto a debug come qualsiasi controller. Ostrel non fornisce mai un controller generico.

## Caricare le rotte

Le rotte dichiarate sui DTO vengono caricate dalla risorsa `ostrel.dto_routes`. La recipe Flex la importa in `config/routes/ostrel.yaml`:

```yaml
ostrel_dto_routes:
    resource: ostrel.dto_routes
```

I DTO vengono trovati tramite l'autoconfigurazione: devono trovarsi in una directory caricata come servizi, come accade per `src/` in un'applicazione Symfony. Sono esclusi dal container: un DTO non è mai un servizio.

## Regole

- L'handler mappa da sé il DTO, con `#[MapRequestPayload]` per un payload o `#[MapQueryString]` per una query string. Nulla viene mappato implicitamente.
- I parametri del percorso sono argomenti dell'handler (`int $id`), mai proprietà del DTO: il DTO descrive solo il payload.
- Gli attributi sono ripetibili: un DTO usato da più rotte le dichiara tutte, ciascuna con il proprio handler.
- Una rotta senza `name` riceve il nome che Symfony assegna a un controller invocabile, derivato dalla classe dell'handler.
- `handler` è consentito solo su una classe. Su un metodo di un controller, è un errore.
- Controller e DTO possono dichiarare rotte nella stessa applicazione.

La compilazione del container fallisce, con un messaggio che indica la classe, quando un handler non è un servizio, non ha un metodo pubblico `__invoke()`, non ha un argomento tipizzato con il DTO, oppure dichiara esso stesso delle rotte.

## Quando usarle

Le rotte sui controller raggruppano le operazioni di una risorsa; le rotte sui DTO mantengono un'operazione per classe. Entrambe offrono le stesse funzionalità: [risposte](responses.md), [errori](errors.md), [collezioni](collections.md) con `#[GetList]` su un DTO di filtro, e [OpenAPI](openapi.md).

`ostrel:make:dto` genera il DTO, e `ostrel:make:handler` l'handler, dichiarandone la rotta sul DTO.

La progettazione è descritta nell'[ADR 0008](../../adr/0008-dto-routes.md).

[^dto]: Data Transfer Object: un oggetto semplice che trasporta dati tra HTTP e l'applicazione.
