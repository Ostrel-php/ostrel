<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\View\EventListener;

use Ostrel\Attribute\GetList;
use Ostrel\Attribute\HttpMethodRoute;
use Ostrel\Pagination\CollectionRepresentation;
use Ostrel\View\Serializer\EntityGuardNormalizer;
use Ostrel\View\StatusSource;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\Serialize;
use Symfony\Component\HttpKernel\Event\ControllerAttributeEvent;
use Symfony\Component\HttpKernel\Event\ViewEvent;
use Symfony\Component\HttpKernel\EventListener\SerializeControllerResultAttributeListener;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Serializer\Encoder\JsonEncode;

/**
 * Serializes the value returned by the controllers of Ostrel routes (ADR 0009),
 * collections in an envelope (ADR 0011).
 *
 * Delegates to the Symfony #[Serialize] listener. Runs before the Symfony
 * controller attributes listener (10000): setting the response stops the
 * propagation, so an explicit #[Serialize] is not handled twice.
 *
 * @internal
 */
final readonly class ViewListener implements EventSubscriberInterface
{
    /**
     * JSON written for API clients, not embedded in HTML: slashes and
     * non-ASCII characters are kept readable. Includes the Symfony default.
     */
    public const int JSON_ENCODE_OPTIONS = \JSON_PRESERVE_ZERO_FRACTION | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE;

    public function __construct(
        private SerializeControllerResultAttributeListener $serializeListener,
        private CollectionRepresentation $collections,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::VIEW => ['onKernelView', 10010],
        ];
    }

    public function onKernelView(ViewEvent $event): void
    {
        $request = $event->getRequest();
        if (!$request->attributes->has(HttpMethodRoute::STATUS_DEFAULT)) {
            return;
        }

        $status = $request->attributes->get(HttpMethodRoute::STATUS_DEFAULT);
        $explicit = $event->controllerMetadata?->getAttributes(Serialize::class)[0] ?? null;
        $explicit = $explicit instanceof Serialize ? $explicit : null;
        $result = $event->getControllerResult();

        [$code, $source] = match (true) {
            \is_int($status) => [$status, StatusSource::Route],
            null !== $explicit => [$explicit->code, StatusSource::Serialize],
            null === $result => [Response::HTTP_NO_CONTENT, StatusSource::NoContent],
            default => [Response::HTTP_OK, StatusSource::Success],
        };
        // Shown in the profiler (ADR 0016)
        $request->attributes->set(StatusSource::ATTRIBUTE, $source);

        $headers = $explicit->headers ?? [];
        $context = [EntityGuardNormalizer::CONTEXT_KEY => true] + ($explicit->context ?? []) + [JsonEncode::OPTIONS => self::JSON_ENCODE_OPTIONS];
        $map = $explicit?->map;

        // Collection routes answer with an envelope (ADR 0011)
        $list = $request->attributes->get(GetList::LIST_DEFAULT);
        if (\is_array($list)) {
            [$result, $linkHeaders] = $this->collections->build($result, false !== ($list['pagination'] ?? true), $map, $request);
            // The Symfony listener serializes the controller result of the event
            $event->setControllerResult($result);
            $headers += $linkHeaders;
            $context += ['xml_root_node_name' => 'collection'];
            // Already applied to the items
            $map = null;
        }

        if (null === $result) {
            $event->setResponse(new Response(null, $code, $headers));

            return;
        }

        $mediaType = $request->attributes->get(FormatNegotiationListener::MEDIA_TYPE_ATTRIBUTE);
        if (\is_string($mediaType) && !self::hasHeader($headers, 'content-type')) {
            $headers['content-type'] = $mediaType;
        }

        $serialize = new Serialize(
            code: $code,
            headers: $headers,
            context: $context,
            map: $map,
            stream: $explicit->stream ?? false,
        );

        $this->serializeListener->onView(new ControllerAttributeEvent($serialize, $event));
    }

    /**
     * @param array<string, mixed> $headers
     */
    private static function hasHeader(array $headers, string $name): bool
    {
        foreach (array_keys($headers) as $header) {
            if (strtolower($header) === $name) {
                return true;
            }
        }

        return false;
    }
}
