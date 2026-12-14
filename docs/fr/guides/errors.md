---
title: Erreurs
description: Chaque erreur renvoyée comme un problème RFC 9457, et comment déclarer les vôtres.
source_blob: 6ebb99e58b85
---

Chaque erreur d'une API Ostrel est renvoyée comme un problème, le format de la [RFC 9457][rfc9457] (Problem Details for HTTP APIs). Cela inclut les erreurs de validation et les requêtes qui ne correspondent à aucune route.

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

## Membres

| Membre | Valeur |
|---|---|
| `type` | Le type de problème de l'exception, `about:blank` si elle n'en a pas |
| `title` | Le titre du type de problème, sinon le message de statut, comme `Not Found` |
| `status` | Le code de statut de la réponse |
| `detail` | Le message de l'exception, lorsqu'il est destiné aux clients (voir plus bas) |
| `instance` | Un identifiant de corrélation, voir plus bas |

En mode debug, Symfony ajoute la classe de l'exception et sa trace.

## Formats

Les problèmes suivent le format de la réponse, négocié à partir de l'en-tête `Accept` (voir [Réponses et formats](responses.md)) :

| Format | Type de média |
|---|---|
| JSON | `application/problem+json` |
| XML | `application/problem+xml`, avec une racine `<problem xmlns="urn:ietf:rfc:7807">` |

Lorsque le client n'accepte aucun format activé, le problème est envoyé en JSON.

## Déclarer un type de problème

Une exception de votre application déclare son type de problème avec `#[Problem]` :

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

Levée par un controller, elle donne :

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

| Argument | Signification | Valeur par défaut |
|---|---|---|
| `type` | URI qui identifie le type de problème | `about:blank` |
| `title` | Résumé court du type de problème | Le message du statut |
| `status` | Code de statut de la réponse | Le statut de l'exception, `500` si ce n'est pas une exception HTTP |

- Le message de l'exception devient `detail`.
- Ses propriétés publiques deviennent des membres d'extension, comme `bookId`.
- Les sous-classes héritent de l'attribut.
- Un statut défini pour l'exception sous `framework.exceptions` est prioritaire sur `status`.

## Messages gardés privés

Le message d'une exception peut contenir des informations internes, comme un nom de classe ou une requête. Le message n'est donc envoyé comme `detail` que lorsqu'il est destiné aux clients :

- les exceptions qui portent `#[Problem]`, y compris celles levées par Ostrel ;
- les erreurs de validation.

Les autres exceptions reçoivent le message de leur statut, comme `Internal Server Error`, sauf en mode debug.

## Identifiant de corrélation

Lorsque l'exception ne définit pas `instance`, Ostrel le remplit avec un nouvel identifiant, `urn:uuid:` suivi d'un UUID. Un client peut le transmettre à votre support, qui retrouve l'erreur dans les logs : avec Monolog, l'enregistrement de log de l'exception le contient sous `problem_instance` dans ses données `extra`.

Une exception définit son propre `instance` avec une propriété publique `instance`. Pour n'envoyer aucun identifiant :

```yaml
# config/packages/ostrel.yaml
ostrel:
    errors:
        instance: none
```

## Erreurs de validation

Les contraintes déclarées sur les DTO transformés par `#[MapRequestPayload]`, `#[MapQueryString]` et `#[MapFilter]` sont vérifiées par le Validator de Symfony. Un échec donne un problème avec le membre `violations` de Symfony, montré en haut de cette page.

| Erreur | Statut |
|---|---|
| Payload impossible à décoder | `400` |
| Payload dans un format non pris en charge | `415` |
| Payload qui échoue à la validation | `422` |
| Filtre, tri ou pagination qui échoue à la validation | `400` |

## Limiter les problèmes à l'API

Par défaut, chaque requête reçoit des réponses de problème. Une application qui sert aussi des pages HTML peut les limiter à certains chemins, avec des expressions régulières :

```yaml
# config/packages/ostrel.yaml
ostrel:
    errors:
        paths: ['^/api/']
```

Les expressions ne sont pas ancrées : `/api` correspond aussi à `/docs/api-guide`. Commencez-les par `^`.

Le chemin est utilisé plutôt que la route, puisqu'une requête qui ne correspond à aucune route n'a pas de route. Les autres requêtes conservent les pages d'erreur de Symfony.

`ostrel.errors.enabled: false` désactive entièrement les problèmes. Voir [Configuration](../configuration.md).

La conception est décrite dans l'[ADR 0010](../../adr/0010-error-handling.md).

[rfc9457]: https://www.rfc-editor.org/rfc/rfc9457
