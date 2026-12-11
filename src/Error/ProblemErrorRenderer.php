<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Error;

use Ostrel\Error\Serializer\ProblemNormalizer;
use Ostrel\View\EventListener\FormatNegotiationListener;
use Ostrel\View\EventListener\ViewListener;
use Ostrel\View\FormatNegotiator;
use Symfony\Component\ErrorHandler\ErrorRenderer\ErrorRendererInterface;
use Symfony\Component\ErrorHandler\Exception\FlattenException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Serializer\Encoder\JsonEncode;
use Symfony\Component\Serializer\SerializerInterface;

/**
 * Renders errors as RFC 9457 problems in the negotiated format (ADR 0010).
 *
 * Decorates the "error_renderer" service; requests out of scope go to it.
 *
 * @internal
 */
final readonly class ProblemErrorRenderer implements ErrorRendererInterface
{
    private const array MEDIA_TYPES = [
        'json' => 'application/problem+json',
        'xml' => 'application/problem+xml',
    ];

    public function __construct(
        private ErrorRendererInterface $inner,
        private SerializerInterface $serializer,
        private RequestStack $requestStack,
        private FormatNegotiator $negotiator,
        private ProblemScope $scope,
        private ProblemInstances $instances,
        private bool $debug = false,
    ) {
    }

    public function render(\Throwable $exception): FlattenException
    {
        $request = $this->requestStack->getMainRequest();
        if (null === $request || !$this->scope->matches($request)) {
            return $this->inner->render($exception);
        }

        $this->instances->assign($exception);
        $format = $this->format($request);

        $headers = ['Content-Type' => self::MEDIA_TYPES[$format], 'Vary' => 'Accept'];
        if ($this->debug) {
            $headers['X-Debug-Exception'] = rawurlencode(substr($exception->getMessage(), 0, 2000));
            $headers['X-Debug-Exception-File'] = rawurlencode($exception->getFile()).':'.$exception->getLine();
        }

        $flattenException = FlattenException::createFromThrowable($exception, null, $headers);

        return $flattenException->setAsString($this->serializer->serialize($flattenException, $format, [
            'exception' => $exception,
            'debug' => $this->debug,
            'xml_root_node_name' => 'problem',
            ProblemNormalizer::CONTEXT_KEY => true,
            JsonEncode::OPTIONS => ViewListener::JSON_ENCODE_OPTIONS,
        ]));
    }

    /**
     * The format negotiated by the view layer, or negotiated now (routing errors); JSON when none is acceptable.
     */
    private function format(Request $request): string
    {
        $format = $request->attributes->has(FormatNegotiationListener::MEDIA_TYPE_ATTRIBUTE)
            ? $request->getRequestFormat()
            : $this->negotiator->negotiate($request->headers->get('Accept'))[0] ?? null;

        return \is_string($format) && isset(self::MEDIA_TYPES[$format]) ? $format : 'json';
    }
}
