<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Routing\EventListener;

use Ostrel\Routing\ApiVersioning;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Tells the clients of a deprecated API version that it is going away (ADR 0023).
 *
 * Sends the Deprecation (RFC 9745) and Sunset (RFC 8594) headers, and a
 * "deprecation" link, on every response of a route of the version.
 *
 * @internal
 */
final readonly class ApiDeprecationListener implements EventSubscriberInterface
{
    /**
     * @param array<string, array{since: string, sunset: string|null, link: string|null}> $deprecated Deprecated versions, by version
     */
    public function __construct(
        private array $deprecated,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::RESPONSE => 'onKernelResponse'];
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        $version = $event->getRequest()->attributes->get(ApiVersioning::VERSION_DEFAULT);
        $deprecation = \is_string($version) ? $this->deprecated[$version] ?? null : null;
        if (null === $deprecation) {
            return;
        }

        $headers = $event->getResponse()->headers;
        $headers->set('Deprecation', '@'.ApiVersioning::date($deprecation['since'])->getTimestamp());
        if (null !== $deprecation['sunset']) {
            $headers->set('Sunset', ApiVersioning::date($deprecation['sunset'])->format('D, d M Y H:i:s \G\M\T'));
        }
        if (null !== $deprecation['link']) {
            $headers->set('Link', \sprintf('<%s>; rel="deprecation"', $deprecation['link']), false);
        }
    }
}
