<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\OpenApi\EventListener;

use Ostrel\OpenApi\OpenApiDocument;
use Ostrel\Routing\ApiVersioning;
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
    /**
     * @param string $prefix Path prefix of an API version, such as "/v{version}" (ADR 0023)
     */
    public function __construct(
        private OpenApiDocument $document,
        private string $path,
        private string $prefix = ApiVersioning::DEFAULT_PREFIX,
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
        if (!$event->isMainRequest() || !\in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            return;
        }

        $path = $request->getPathInfo();
        $version = null;
        if ($this->path !== $path) {
            // The document of a version is served under its prefix: "/v2/openapi.json"
            [$before, $after] = explode('{version}', $this->prefix, 2);
            $pattern = '#^'.preg_quote($before, '#').'([A-Za-z0-9._-]+)'.preg_quote($after.$this->path, '#').'$#';
            if (1 !== preg_match($pattern, $path, $matches) || !\in_array($matches[1], $this->document->versions(), true)) {
                return;
            }
            $version = $matches[1];
        }

        $event->setResponse(new Response($this->document->json($version), Response::HTTP_OK, ['Content-Type' => 'application/json']));
    }
}
