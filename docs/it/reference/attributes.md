---
title: Attributi e classi
description: Tutti gli attributi di Ostrel, con i loro argomenti, e le classi che un controller riceve o restituisce.
source_blob: fb9e437aa234
---

## Attributi di rotta

`#[Get]`, `#[Post]`, `#[Put]`, `#[Patch]` e `#[Delete]`, in `Ostrel\Attribute`, dichiarano una rotta con un metodo HTTP fisso. Si applicano a un metodo di un controller, a una classe controller per un controller invocabile, oppure a un DTO di input con `handler`. Sono ripetibili.

Accettano gli argomenti dell'attributo [`#[Route]`][symfony-route] di Symfony, tranne `methods`, più:

| Argomento | Tipo | Significato |
|---|---|---|
| `status` | `?int` | Codice di stato della risposta. Vedi [Risposte e formati](../guides/responses.md#codice-di-stato) |
| `handler` | `?class-string` | Classe invocabile che gestisce una rotta dichiarata su un DTO. Consentito solo su una classe. Vedi [Rotte sui DTO](../guides/dto-routes.md) |

Gli argomenti di Symfony: `path`, `name`, `requirements`, `options`, `defaults`, `host`, `schemes`, `condition`, `priority`, `locale`, `format`, `utf8`, `stateless`, `firewall`, `env` e `alias`.

## `#[GetList]`

Una rotta `GET` che restituisce una collezione. Accetta gli argomenti degli attributi di rotta, più:

| Argomento | Tipo | Predefinito | Significato |
|---|---|---|---|
| `pagination` | `bool\|'cursor'` | `true` | `true` per i numeri di pagina, `'cursor'` per i cursori, `false` per nessuna paginazione |
| `itemsPerPage` | `?int` | `ostrel.pagination.items_per_page` | Dimensione della pagina quando il client non ne indica una |
| `sortable` | `list<string>` | `[]` | Campi su cui il client può ordinare |
| `defaultSort` | `?string` | `null` | Ordinamento quando il client non ne indica uno, come `-year,title`. Solo campi ordinabili |

Un valore non valido, come una dimensione della pagina inferiore a 1 o un ordinamento predefinito su un campo non ordinabile, viene rifiutato quando l'attributo viene letto. Vedi [Collezioni](../guides/collections.md).

## `#[MapFilter]`

Sull'argomento filtro di una rotta di collezione. È il `#[MapQueryString]` di Symfony, con gli stessi argomenti, salvo che `validationFailedStatusCode` vale `400` per impostazione predefinita invece di `404`.

| Argomento | Tipo | Predefinito |
|---|---|---|
| `serializationContext` | `array` | `[]` |
| `validationGroups` | `string\|GroupSequence\|Closure\|array\|null` | `null` |
| `resolver` | `class-string` | `RequestPayloadValueResolver::class` |
| `validationFailedStatusCode` | `int` | `400` |
| `key` | `?string` | `null` |
| `mapWhenEmpty` | `bool` | `false` |

## `#[Problem]`

Su una classe di eccezione, ne dichiara il tipo di problema [RFC 9457][rfc9457]. Ereditato dalle sottoclassi.

| Argomento | Tipo | Predefinito | Significato |
|---|---|---|---|
| `type` | `?string` | `about:blank` | URI che identifica il tipo di problema |
| `title` | `?string` | La reason phrase dello stato | Breve sintesi del tipo di problema |
| `status` | `?int` | Lo stato dell'eccezione | Codice di stato; `framework.exceptions` ha la precedenza |

Il messaggio dell'eccezione diventa `detail`, e le sue proprietà pubbliche membri di estensione, tranne `instance`. Vedi [Errori](../guides/errors.md).

## `#[ApiDoc]`

Su un metodo di un controller, una classe controller o un DTO che dichiara rotte, completa la descrizione OpenAPI. Il metodo ha la precedenza sulla classe.

| Argomento | Tipo | Predefinito |
|---|---|---|
| `summary` | `?string` | Il primo paragrafo del PHPDoc |
| `description` | `?string` | I paragrafi successivi del PHPDoc |
| `tags` | `?list<string>` | Il nome breve del controller o del DTO |
| `deprecated` | `?bool` | Il tag `@deprecated` del PHPDoc |
| `problems` | `list<class-string<Throwable>>` | `[]` |

Vedi [OpenAPI](../guides/openapi.md).

## `#[ApiVersion]`

Su una classe controller, un metodo di un controller o un DTO che dichiara rotte, serve le rotte in una o più versioni dell'API, sotto il prefisso di ciascuna versione. Il metodo ha la precedenza sulla classe.

| Argomento | Tipo | Significato |
|---|---|---|
| `...$versions` | `string` | Una o più versioni, composte da lettere, cifre, `.`, `_` e `-` |

Vedi [Versioni dell'API](../guides/versioning.md).

## `#[FilterBy]`

In `Ostrel\Bridge\Doctrine`. Su una proprietà di un DTO di filtro, indica a `QueryFilter` come confrontarla.

| Argomento | Tipo | Predefinito | Significato |
|---|---|---|---|
| `operator` | `FilterOperator` | `FilterOperator::Equal` | `Equal`, `GreaterThan`, `GreaterThanOrEqual`, `LessThan`, `LessThanOrEqual`, `Contains`, `StartsWith` |
| `field` | `?string` | Il nome della proprietà | Campo dell'entità radice, o percorso DQL come `a.name` |
| `apply` | `bool` | `true` | `false` lascia la proprietà all'applicazione |

Vedi [Liste con il bridge](../doctrine/lists.md).

## Argomenti del controller

| Classe | Disponibile su | Contenuto |
|---|---|---|
| `Ostrel\Pagination\Pagination` | Rotte `#[GetList]` paginate per numero di pagina | `page`, `itemsPerPage`, `offset()`, `limit()` |
| `Ostrel\Pagination\CursorPagination` | Rotte `#[GetList]` con `pagination: 'cursor'` | `cursor`, `null` per la prima pagina, e `itemsPerPage` |
| `Ostrel\Sorting\Sort` | Rotte `#[GetList]` con campi `sortable` | Una lista di `SortField`, ciascuno con un `field` e una `\SortDirection`; `direction($field)`, `isEmpty()` |

Richiederne uno su un'altra rotta è un errore.

## Risultati

`Ostrel\Pagination\Page`, restituita dalle rotte `#[GetList]` paginate:

| Membro | Significato |
|---|---|
| `new Page($items, $pagination, $totalItems = null)` | Una pagina, con o senza totale |
| `Page::fromArray($items, $pagination)` | Suddivide una lista tenuta in memoria |
| `withItems($items)` | La stessa pagina con altri elementi, come DTO di output |
| `items`, `pagination`, `totalItems` | Gli elementi, la paginazione e il totale |
| `totalPages()`, `hasPrevious()`, `hasNext()` | Calcolati a partire dai precedenti |

`Page` è generica: `@return Page<BookView>` fornisce a OpenAPI il tipo degli elementi.

`Ostrel\Pagination\CursorPage`, restituita dalle rotte con `pagination: 'cursor'`, è anch'essa generica:

| Membro | Significato |
|---|---|
| `new CursorPage($items, $pagination, $next = null, $previous = null)` | Una pagina, con i cursori della pagina successiva e di quella precedente |
| `withItems($items)` | La stessa pagina con altri elementi, come DTO di output |
| `items`, `pagination`, `next`, `previous` | Gli elementi, la paginazione e i cursori, `null` quando la pagina corrispondente non esiste |

## Servizi

| Servizio | Uso |
|---|---|
| `Ostrel\Bridge\Doctrine\QueryFilter` | `apply(QueryBuilder $query, object $filter)`: aggiunge le condizioni di un DTO di filtro |
| `Ostrel\Bridge\Doctrine\QueryPaginator` | `paginate(QueryBuilder $query, Pagination $pagination, ...)`: ordina, pagina e mappa una query. `paginateByCursor(QueryBuilder $query, CursorPagination $pagination, ...)` fa lo stesso con un cursore |
| `Ostrel\OpenApi\OpenApiProcessorInterface` | Implementata dai tuoi servizi per modificare il documento OpenAPI |
| `Ostrel\Security\UnauthorizedHandler` | Entry point e failure handler di un firewall di Symfony Security, che risponde ai `401` con problemi. Registrato come `ostrel.security.unauthorized_handler` quando `symfony/security-http` è installato, vedi [Autenticazione](../cookbook/authentication.md) |

`Ostrel\Security\UnauthorizedException`, il problema `401` che lancia, può essere elencata in `#[ApiDoc(problems: [...])]`.

## Comandi

| Comando | Uso |
|---|---|
| `ostrel:openapi:dump` | Scrive il documento OpenAPI. Opzioni: `--format=json\|yaml`, `--output=<file>`, `--api-version=<version>` |
| `ostrel:make:*` | Generano codice, vedi [Comandi maker](../tools/maker.md) |

## Compatibilità

Gli attributi, le classi e i servizi di questa pagina, `Ostrel\OstrelBundle`, le chiavi di [configurazione](../configuration.md) e i comandi formano l'API pubblica di Ostrel. Ne fa parte anche il comportamento HTTP: parametri di query, involucro delle collezioni, header `Link`, codici di stato e membri delle risposte di problema.

A partire dalla versione 1.0, una versione minore non rompe mai l'API pubblica. Una funzionalità viene rimossa solo in una versione maggiore, dopo una versione minore in cui genera una deprecazione. Prima della 1.0, una versione minore può ancora romperla: il changelog indica allora cosa modificare.

Tutte le altre classi sono marcate `@internal`, e PHPStan ne segnala l'uso nel tuo codice. Non sono coperti: il codice scritto dal maker, che appartiene alla tua applicazione, il contenuto del documento OpenAPI, il pannello del profiler e i messaggi di errore.

La politica è descritta nell'[ADR 0021](../../adr/0021-public-api-and-compatibility.md).

[symfony-route]: https://symfony.com/doc/current/routing.html
[rfc9457]: https://www.rfc-editor.org/rfc/rfc9457
