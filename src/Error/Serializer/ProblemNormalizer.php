<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Error\Serializer;

use Ostrel\Error\ProblemInstances;
use Ostrel\Error\ProblemSource;
use Ostrel\View\Serializer\EntityGuardNormalizer;
use Symfony\Component\ErrorHandler\Exception\FlattenException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Component\Serializer\SerializerAwareInterface;
use Symfony\Component\Serializer\SerializerInterface;

/**
 * Completes the problem built by the Symfony ProblemNormalizer to follow
 * RFC 9457 and #[Problem] (ADR 0010).
 *
 * Only acts on the problems rendered by the Ostrel error renderer.
 *
 * @internal
 */
final class ProblemNormalizer implements NormalizerInterface, SerializerAwareInterface
{
    public const string CONTEXT_KEY = 'ostrel_problem';

    /**
     * Default type of the Symfony ProblemNormalizer, replaced by "about:blank".
     */
    private const string SYMFONY_DEFAULT_TYPE = 'https://tools.ietf.org/html/rfc2616#section-10';

    private const array MEMBERS = ['type', 'title', 'status', 'detail', 'instance'];

    private const string XML_NAMESPACE = 'urn:ietf:rfc:7807';

    private ?SerializerInterface $serializer = null;

    public function __construct(
        private readonly NormalizerInterface $inner,
        private readonly ProblemInstances $instances,
    ) {
    }

    public function setSerializer(SerializerInterface $serializer): void
    {
        $this->serializer = $serializer;
    }

    /**
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>
     */
    public function normalize(mixed $data, ?string $format = null, array $context = []): array
    {
        if (!$data instanceof FlattenException) {
            throw new \InvalidArgumentException(\sprintf('The object must be a "%s".', FlattenException::class));
        }

        $normalized = $this->inner->normalize($data, $format, $context);
        /** @var array<string, mixed> $normalized */
        $normalized = \is_array($normalized) ? $normalized : [];
        $exception = $context['exception'] ?? null;
        $exception = $exception instanceof \Throwable ? $exception : null;

        $status = $data->getStatusCode();
        $reasonPhrase = Response::$statusTexts[$status] ?? 'Unknown error';
        [$problem, $source] = null !== $exception ? ProblemSource::find($exception) ?? [null, null] : [null, null];

        if (null !== $problem) {
            $members = [
                'type' => $problem->type ?? 'about:blank',
                'title' => $problem->title ?? $reasonPhrase,
                'status' => $status,
                // Messages of #[Problem] exceptions are meant for clients
                'detail' => '' !== $source->getMessage() ? $source->getMessage() : $reasonPhrase,
            ];
        } elseif (self::SYMFONY_DEFAULT_TYPE === ($normalized['type'] ?? null)) {
            $members = [
                'type' => 'about:blank',
                'title' => $reasonPhrase,
                'status' => $status,
                // The reason phrase, or the message in debug mode
                'detail' => $normalized['detail'] ?? $reasonPhrase,
            ];
        } else {
            // Typed by Symfony, such as validation errors
            $members = array_intersect_key($normalized, array_flip(self::MEMBERS)) + ['status' => $status];
        }

        if (null !== $exception && null !== $instance = $this->instances->get($exception) ?? $this->instances->assign($exception)) {
            $members['instance'] = $instance;
        }

        $members += null !== $source ? $this->extensions($source, $format, $context) : [];
        $members += array_diff_key($normalized, array_flip(self::MEMBERS));

        return 'xml' === $format ? ['@xmlns' => self::XML_NAMESPACE] + $members : $members;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof FlattenException && true === ($context[self::CONTEXT_KEY] ?? false);
    }

    public function getSupportedTypes(?string $format): array
    {
        // Depends on the context: not cacheable
        return [FlattenException::class => false];
    }

    /**
     * The public properties of the exception, except the RFC 9457 members.
     *
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>
     */
    private function extensions(\Throwable $exception, ?string $format, array $context): array
    {
        $extensions = [];
        foreach ((new \ReflectionObject($exception))->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
            if ($property->isStatic() || \in_array($property->name, self::MEMBERS, true) || !$property->isInitialized($exception)) {
                continue;
            }

            $value = $property->getValue($exception);
            if ((\is_object($value) || \is_array($value)) && $this->serializer instanceof NormalizerInterface) {
                // Entities stay forbidden in error responses too
                $value = $this->serializer->normalize($value, $format, [EntityGuardNormalizer::CONTEXT_KEY => true]);
            }

            $extensions[$property->name] = $value;
        }

        return $extensions;
    }
}
