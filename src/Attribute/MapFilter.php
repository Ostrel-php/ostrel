<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Attribute;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Controller\ArgumentResolver\RequestPayloadValueResolver;
use Symfony\Component\Validator\Constraints\GroupSequence;

/**
 * Maps the query string of a collection route to a filter DTO (ADR 0013).
 *
 * A #[MapQueryString] whose invalid values give a 400 problem instead of
 * the 404 of Symfony, like the pagination and sorting parameters.
 */
#[\Attribute(\Attribute::TARGET_PARAMETER)]
final class MapFilter extends MapQueryString
{
    /**
     * @param array<string, mixed>                             $serializationContext       The serialization context to use when deserializing the query string
     * @param string|GroupSequence|\Closure|array<string>|null $validationGroups           The validation groups to use when validating the filter
     * @param class-string                                     $resolver                   The class name of the resolver to use
     * @param int                                              $validationFailedStatusCode The HTTP code to return if the validation fails
     */
    public function __construct(
        array $serializationContext = [],
        string|GroupSequence|\Closure|array|null $validationGroups = null,
        string $resolver = RequestPayloadValueResolver::class,
        int $validationFailedStatusCode = Response::HTTP_BAD_REQUEST,
        ?string $key = null,
        bool $mapWhenEmpty = false,
    ) {
        parent::__construct($serializationContext, $validationGroups, $resolver, $validationFailedStatusCode, $key, $mapWhenEmpty);
    }
}
