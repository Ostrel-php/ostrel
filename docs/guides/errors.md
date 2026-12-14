---
title: Errors
description: Every error answered as an RFC 9457 problem, and how to declare your own.
---

Every error of an Ostrel API is answered as a problem, the format of [RFC 9457][rfc9457] (Problem Details for HTTP APIs). This includes validation errors and requests matching no route.

```json
{
    "type": "https://symfony.com/errors/validation",
    "title": "Validation Failed",
    "status": 422,
    "detail": "title: This value should not be blank.",
    "instance": "urn:uuid:65c5ddec-e328-41e3-a9c2-61827ccfe66f",
    "violations": [
        {
            "propertyPath": "title",
            "title": "This value should not be blank.",
            "template": "This value should not be blank.",
            "parameters": {"{{ value }}": "\"\""},
            "type": "urn:uuid:c1051bb4-d103-4f74-8988-acbcafc7fdc3"
        }
    ]
}
```

## Members

| Member | Value |
|---|---|
| `type` | The problem type of the exception, `about:blank` when it has none |
| `title` | The title of the problem type, otherwise the reason phrase of the status, such as `Not Found` |
| `status` | The status code of the response |
| `detail` | The message of the exception, when it is meant for clients (see below) |
| `instance` | A correlation identifier, see below |

In debug mode, Symfony adds the class of the exception and its trace.

## Formats

Problems follow the format of the response, negotiated from the `Accept` header (see [Responses and formats](responses.md)):

| Format | Media type |
|---|---|
| JSON | `application/problem+json` |
| XML | `application/problem+xml`, with a `<problem xmlns="urn:ietf:rfc:7807">` root |

When the client accepts no enabled format, the problem is sent in JSON.

## Declaring a problem type

An exception of your application declares its problem type with `#[Problem]`:

```php
namespace App\Exception;

use Ostrel\Attribute\Problem;

#[Problem(type: 'https://api.example.com/problems/book-not-found', title: 'Book not found', status: 404)]
final class BookNotFound extends \RuntimeException
{
    public function __construct(public readonly int $bookId)
    {
        parent::__construct(\sprintf('No book has the identifier %d.', $bookId));
    }
}
```

Thrown by a controller, it gives:

```json
{
    "type": "https://api.example.com/problems/book-not-found",
    "title": "Book not found",
    "status": 404,
    "detail": "No book has the identifier 99.",
    "instance": "urn:uuid:25dfd9e2-c237-487e-ab38-0e56081d261e",
    "bookId": 99
}
```

| Argument | Meaning | Default |
|---|---|---|
| `type` | URI identifying the problem type | `about:blank` |
| `title` | Short summary of the problem type | The reason phrase of the status |
| `status` | Status code of the response | The status of the exception, `500` when it is not an HTTP exception |

- The message of the exception becomes `detail`.
- Its public properties become extension members, such as `bookId`.
- Subclasses inherit the attribute.
- A status set for the exception under `framework.exceptions` takes precedence over `status`.

## Messages kept private

An exception message may hold internal information, such as a class name or a query. So the message is only sent as `detail` when it is meant for clients:

- exceptions carrying `#[Problem]`, including those thrown by Ostrel;
- validation errors.

Other exceptions get the reason phrase of their status, such as `Internal Server Error`, unless debug mode is on.

## Correlation identifier

When the exception does not set `instance`, Ostrel fills it with a new identifier, `urn:uuid:` followed by a UUID. A client can send it to your support, who finds the error in the logs: with Monolog, the log record of the exception holds it as `problem_instance` in its `extra` data.

An exception sets its own `instance` with a public `instance` property. To send no identifier at all:

```yaml
# config/packages/ostrel.yaml
ostrel:
    errors:
        instance: none
```

## Validation errors

Constraints declared on the DTOs mapped by `#[MapRequestPayload]`, `#[MapQueryString]` and `#[MapFilter]` are checked by the Symfony Validator. A failure gives a problem with the `violations` member of Symfony, shown at the top of this page.

| Error | Status |
|---|---|
| Payload that cannot be decoded | `400` |
| Payload in a format that is not supported | `415` |
| Payload failing validation | `422` |
| Filter, sort or pagination failing validation | `400` |

## Restricting problems to the API

By default, every request gets problem responses. An application also serving HTML pages can restrict them to some paths, with regular expressions:

```yaml
# config/packages/ostrel.yaml
ostrel:
    errors:
        paths: ['^/api/']
```

The expressions are not anchored: `/api` also matches `/docs/api-guide`. Start them with `^`.

The path is used rather than the route, since a request matching no route has no route. The other requests keep the Symfony error pages.

`ostrel.errors.enabled: false` turns problems off entirely. See [Configuration](../configuration.md).

The design is described in [ADR 0010](../adr/0010-error-handling.md).

[rfc9457]: https://www.rfc-editor.org/rfc/rfc9457
