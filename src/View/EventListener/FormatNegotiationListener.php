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
use Symfony\Component\HttpFoundation\Response;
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
            // After the router (32) and the firewall (8): a client without credentials gets a 401, not a 406
            KernelEvents::REQUEST => ['onKernelRequest', 7],
            KernelEvents::RESPONSE => 'onKernelResponse',
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();

        // Not an Ostrel route, a format fixed by the route, or a controller returning nothing to serialize
        if (!$request->attributes->has(HttpMethodRoute::STATUS_DEFAULT) || $request->attributes->has('_format') || self::returnsNoValue($request->attributes->get('_controller'))) {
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

    /**
     * Whether the controller declares a return type with nothing to serialize: a Response, void, never or null.
     */
    private static function returnsNoValue(mixed $controller): bool
    {
        if (!\is_string($controller)) {
            return false;
        }
        [$class, $method] = str_contains($controller, '::') ? explode('::', $controller, 2) : [$controller, '__invoke'];
        if (!method_exists($class, $method)) {
            return false;
        }

        $type = new \ReflectionMethod($class, $method)->getReturnType();
        $types = match (true) {
            $type instanceof \ReflectionNamedType => $type->allowsNull() && 'null' !== $type->getName() && 'mixed' !== $type->getName() ? [$type->getName(), 'null'] : [$type->getName()],
            $type instanceof \ReflectionUnionType => array_map(static fn (\ReflectionType $type): string => $type instanceof \ReflectionNamedType ? $type->getName() : 'mixed', $type->getTypes()),
            default => ['mixed'],
        };

        foreach ($types as $name) {
            if (!\in_array($name, ['void', 'never', 'null'], true) && !is_a($name, Response::class, true)) {
                return false;
            }
        }

        return true;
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
