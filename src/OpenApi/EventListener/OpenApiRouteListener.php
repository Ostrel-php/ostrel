<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\OpenApi\EventListener;

use Ostrel\OpenApi\OpenApiDocument;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Serves the OpenAPI document at "ostrel.openapi.path" (ADR 0014).
 *
 * Runs before the router, so that no route has to be imported.
 *
 * @internal
 */
final readonly class OpenApiRouteListener implements EventSubscriberInterface
{
    public function __construct(
        private OpenApiDocument $document,
        private string $path,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // Before the router (32)
        return [KernelEvents::REQUEST => ['onKernelRequest', 34]];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || $this->path !== $request->getPathInfo() || !\in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            return;
        }

        $event->setResponse(new Response($this->document->json(), Response::HTTP_OK, ['Content-Type' => 'application/json']));
    }
}
