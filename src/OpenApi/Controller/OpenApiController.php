<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\OpenApi\Controller;

use Ostrel\OpenApi\OpenApiDocument;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Serves the OpenAPI document, of the API or of a version (ADR 0014, ADR 0023).
 *
 * A route, loaded with the "ostrel.dto_routes" resource: the firewall and
 * access_control of Symfony Security apply to it.
 *
 * @internal
 */
final readonly class OpenApiController
{
    public function __construct(
        private OpenApiDocument $document,
    ) {
    }

    public function __invoke(?string $version = null): Response
    {
        if (null !== $version && !\in_array($version, $this->document->versions(), true)) {
            throw new NotFoundHttpException(\sprintf('The API has no version "%s".', $version));
        }

        return new Response($this->document->json($version), Response::HTTP_OK, ['Content-Type' => 'application/json']);
    }
}
