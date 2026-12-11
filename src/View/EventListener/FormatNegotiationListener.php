<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\View\EventListener;

use Ostrel\Attribute\HttpMethodRoute;
use Ostrel\View\Exception\NotAcceptableFormatException;
use Ostrel\View\FormatNegotiator;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Negotiates the response format of Ostrel routes (ADR 0009).
 *
 * Runs right after the router, so that an unacceptable request fails
 * before its controller runs.
 *
 * @internal
 */
final readonly class FormatNegotiationListener implements EventSubscriberInterface
{
    /**
     * Request attribute holding the negotiated media type.
     */
    public const string MEDIA_TYPE_ATTRIBUTE = '_ostrel_media_type';

    private const string NEGOTIATED_ATTRIBUTE = '_ostrel_negotiated';

    public function __construct(
        private FormatNegotiator $negotiator,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            // RouterListener runs at 32
            KernelEvents::REQUEST => ['onKernelRequest', 31],
            KernelEvents::RESPONSE => 'onKernelResponse',
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();

        // Not an Ostrel route, or a format fixed by the route
        if (!$request->attributes->has(HttpMethodRoute::STATUS_DEFAULT) || $request->attributes->has('_format')) {
            return;
        }

        $request->attributes->set(self::NEGOTIATED_ATTRIBUTE, true);

        $negotiated = $this->negotiator->negotiate($request->headers->get('Accept'));
        if (null === $negotiated) {
            throw new NotAcceptableFormatException(\sprintf('None of the media types accepted by the client is supported. Supported media types: "%s".', implode('", "', $this->negotiator->getMediaTypes())));
        }

        [$format, $mediaType] = $negotiated;
        $request->setRequestFormat($format);
        $request->attributes->set(self::MEDIA_TYPE_ATTRIBUTE, $mediaType);
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        $response = $event->getResponse();
        // Error responses already vary on Accept
        if ($event->getRequest()->attributes->get(self::NEGOTIATED_ATTRIBUTE) && !\in_array('Accept', $response->getVary(), true)) {
            $response->setVary('Accept', false);
        }
    }
}
