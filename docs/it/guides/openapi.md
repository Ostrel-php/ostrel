---
title: OpenAPI
description: Il documento OpenAPI 3.1 della tua API, generato dal codice.
source_blob: 1ff7a87df3b3
---

Ostrel genera il documento [OpenAPI 3.1][openapi] della tua API a partire da ciò che il codice dichiara già: rotte, payload, DTO di output, vincoli di validazione, collezioni e problemi. Non serve alcun attributo OpenAPI.

## Ottenere il documento

Il documento viene costruito durante il warmup della cache, mai durante una richiesta. In modalità debug, viene ricostruito quando cambia una rotta o una classe descritta.

Scrivilo sullo standard output o in un file, per la CI, le esportazioni e la generazione di client:

```bash
php bin/console ostrel:openapi:dump
php bin/console ostrel:openapi:dump --output=openapi.json
php bin/console ostrel:openapi:dump --format=yaml   # Needs symfony/yaml
```

Servilo via HTTP impostandone il percorso:

```yaml
# config/packages/ostrel.yaml
ostrel:
    openapi:
        path: /openapi.json
        info:
            title: Library API
            version: 1.2.0
            description: Books and authors.
```

Il percorso non è impostato per impostazione predefinita, così che la superficie dell'API non venga pubblicata per errore. Il documento viene servito in JSON, da una rotta della risorsa `ostrel.dto_routes` che ogni applicazione Ostrel importa. Symfony Security si applica a questa rotta come a qualsiasi altra: proteggila con `access_control`.

```yaml
# config/packages/security.yaml
security:
    access_control:
        - { path: ^/openapi\.json$, roles: ROLE_ADMIN }
```

Non è inclusa alcuna interfaccia di documentazione: qualsiasi visualizzatore OpenAPI può leggere il documento.

Con le [versioni dell'API](versioning.md), ogni versione ha il proprio documento, servito sotto il prefisso della versione (`/v2/openapi.json`) e scritto con `--api-version=2`.

## Cosa viene descritto

Vengono descritte solo le rotte dichiarate con un attributo Ostrel: un `#[Route]` di Symfony non dice abbastanza sulle sue risposte. Un processor può aggiungerne altre (vedi sotto).

| Sorgente | Descrizione |
|---|---|
| Rotta | Percorso, metodo e parametri del percorso; i `requirements` dei parametri stringa diventano un `pattern` |
| `#[MapRequestPayload]`, o il DTO che dichiara la rotta | Corpo della richiesta |
| `#[MapUploadedFile]` | Un corpo della richiesta `multipart/form-data`, una proprietà binaria per file; i `mimeTypes` di un vincolo `File` ne indicano il tipo di contenuto |
| Tipo di ritorno, o la destinazione di `#[Serialize(map: ...)]` | Corpo della risposta, con lo stato della rotta |
| `#[GetList]` | L'involucro della collezione, i parametri di paginazione (numero di pagina o cursore) con i loro limiti, il parametro `sort` con i valori accettati |
| `#[MapFilter]`, `#[MapQueryString]` | Un parametro della query string per proprietà, `price[gte]` per le proprietà annidate |
| Vincoli di validazione | Parole chiave JSON Schema: `minLength`, `maximum`, `enum`, `format`... |
| Problemi | Gli errori con cui ogni operazione può rispondere, vedi sotto |

Ogni formato attivo, `application/json` e `application/xml`, condivide gli stessi schemi.

Vengono letti anche i tipi generici scritti nel PHPDoc: `@return Page<BookView>` descrive gli elementi di una pagina, `@var list<string>` un array di stringhe.

### Vincoli di validazione

I vincoli Symfony di un DTO diventano parole chiave JSON Schema. Ad esempio:

```php
final readonly class CreateBook
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 200)]
        public string $title,
        #[Assert\Range(min: 1450, max: 2100)]
        public ?int $year = null,
    ) {
    }
}
```

`title` è obbligatorio, con `minLength: 1` e `maxLength: 200`; `year` riceve `minimum: 1450` e `maximum: 2100`. I vincoli senza un equivalente JSON Schema, come `Callback`, `Expression` o i tuoi, vengono tralasciati: il documento può essere meno rigoroso della validazione, mai più rigoroso. L'[ADR 0014](../../adr/0014-openapi.md) elenca tutti i vincoli tradotti.

### Problemi

Lo schema `Problem` è condiviso, in `application/problem+json` e `application/problem+xml`. Ogni operazione elenca i problemi che può produrre:

- `400` per un filtro, un ordinamento o una pagina non validi;
- `400`, `415` e `422` per un corpo della richiesta malformato, in un formato non supportato o non valido;
- `406` quando il formato è negoziato;
- le eccezioni dichiarate con `#[ApiDoc(problems: [...])]`, vedi sotto.

Un'eccezione con un tipo [`#[Problem]`](errors.md) riceve un proprio schema, che estende `Problem` con il suo `type`, il suo `title` e le sue proprietà pubbliche.

## Descrizioni

Il riepilogo e la descrizione di un'operazione provengono dal PHPDoc del metodo del controller, o del DTO che dichiara la rotta: il primo paragrafo è il riepilogo, i successivi la descrizione. I parametri del percorso sono descritti dai tag `@param` del metodo, le proprietà dal proprio PHPDoc, e `@deprecated` contrassegna l'operazione come deprecata.

```php
/**
 * Read a book.
 *
 * The book is returned with its author.
 *
 * @param int $id Identifier of the book
 */
#[Get('/books/{id}')]
public function show(int $id): BookView
```

Le operazioni sono raggruppate per tag: il nome breve del controller, o del DTO, senza il suffisso `Controller` (`Book` per `BookController`).

## `#[ApiDoc]`

`#[ApiDoc]` completa ciò che il codice non può esprimere. Si applica a un metodo di un controller, a una classe controller, per tutte le sue operazioni, o a un DTO che dichiara rotte; il metodo ha la precedenza sulla classe.

```php
use Ostrel\Attribute\ApiDoc;

#[ApiDoc(summary: 'Read a book', tags: ['Catalog'], problems: [BookNotFound::class])]
#[Get('/books/{id}')]
public function show(int $id): BookView
```

| Argomento | Significato | Predefinito |
|---|---|---|
| `summary` | Breve riepilogo | Il primo paragrafo del PHPDoc |
| `description` | Descrizione più lunga | I paragrafi successivi del PHPDoc |
| `tags` | Tag che raggruppano l'operazione | Il nome breve del controller o del DTO |
| `deprecated` | Se l'operazione è deprecata | Il tag `@deprecated` del PHPDoc |
| `problems` | Eccezioni con cui l'operazione può rispondere | Nessuna |
| `hidden` | Se l'operazione viene esclusa dal documento, come una rotta interna o di amministrazione | `false` |

Lo stato di un'eccezione dichiarata proviene da `framework.exceptions`, poi dal suo `#[Problem]`, poi dall'eccezione stessa quando è un'eccezione HTTP costruita senza argomenti, come `NotFoundHttpException`; `500` quando non è un'eccezione HTTP. Anche le eccezioni Symfony costruite con argomenti, `UnauthorizedHttpException` e `MethodNotAllowedHttpException`, sono note. Un'altra eccezione HTTP che riceve il proprio stato nel costruttore interrompe la costruzione del documento: dichiarane lo stato con `#[Problem(status: ...)]`.

Il documento descrive un'operazione per percorso e metodo. Due rotte che condividono entrambi, e che differiscono solo per l'host o per la condizione, interrompono la costruzione del documento: escludine una con `#[ApiDoc(hidden: true)]`.

## Processor

Per ciò che Ostrel non può conoscere, come gli schemi di sicurezza, i server o gli esempi, un servizio che implementa `OpenApiProcessorInterface` riceve il documento e lo restituisce modificato:

```php
namespace App\OpenApi;

use Ostrel\OpenApi\OpenApiProcessorInterface;

final class SecurityProcessor implements OpenApiProcessorInterface
{
    public function process(array $document): array
    {
        $document['components']['securitySchemes']['bearer'] = ['type' => 'http', 'scheme' => 'bearer'];
        $document['security'] = [['bearer' => []]];

        return $document;
    }
}
```

I processor sono autoconfigurati, e vengono eseguiti in ordine di priorità decrescente del loro tag `ostrel.openapi.processor`. Vengono eseguiti quando il documento viene costruito, non a ogni richiesta. Nell'array che ricevono, gli oggetti JSON vuoti sono istanze di `\stdClass`.

## Verificare il documento in CI

Esportare il documento in CI e confrontarlo con la release precedente mostra ogni modifica del contratto dell'API, comprese quelle che romperebbero i client:

```bash
php bin/console ostrel:openapi:dump --output=openapi.json
git diff --exit-code openapi.json
```

`ostrel.openapi.enabled: false` disattiva la generazione. Vedi [Configurazione](../configuration.md).

La progettazione è descritta nell'[ADR 0014](../../adr/0014-openapi.md).

[openapi]: https://spec.openapis.org/oas/v3.1.2.html
