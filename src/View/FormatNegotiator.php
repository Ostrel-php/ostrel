<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\View;

use Symfony\Component\HttpFoundation\AcceptHeader;

/**
 * Selects the response format from an Accept header (ADR 0009).
 *
 * Each enabled format gets the quality of the most specific Accept range
 * matching its canonical media type; aliases only count when requested
 * explicitly. The highest quality wins, ties go to the configuration order.
 *
 * @internal
 */
final readonly class FormatNegotiator
{
    /**
     * Media types of each supported format, canonical first.
     */
    private const array MEDIA_TYPES = [
        'json' => ['application/json', 'application/x-json'],
        // RFC 7303 recommends application/xml over text/xml
        'xml' => ['application/xml', 'text/xml', 'application/x-xml'],
    ];

    /**
     * @param non-empty-list<string> $formats Enabled formats, by order of preference
     */
    public function __construct(
        private array $formats,
    ) {
        foreach ($formats as $format) {
            if (!isset(self::MEDIA_TYPES[$format])) {
                throw new \InvalidArgumentException(\sprintf('Unsupported format "%s".', $format));
            }
        }
    }

    /**
     * @return array{string, string}|null The format and the media type to answer with, null when none is acceptable
     */
    public function negotiate(?string $acceptHeader): ?array
    {
        if (null === $acceptHeader || '' === trim($acceptHeader)) {
            $format = \in_array('json', $this->formats, true) ? 'json' : $this->formats[0];

            return [$format, self::MEDIA_TYPES[$format][0]];
        }

        $accept = AcceptHeader::fromString($acceptHeader);
        $best = null;
        $bestQuality = 0.0;

        foreach ($this->formats as $format) {
            foreach (self::MEDIA_TYPES[$format] as $index => $mediaType) {
                $item = 0 === $index || $accept->has($mediaType) ? $accept->get($mediaType) : null;
                if (null !== $item && $item->getQuality() > $bestQuality) {
                    $best = [$format, $mediaType];
                    $bestQuality = $item->getQuality();
                }
            }
        }

        return $best;
    }

    /**
     * @return list<string> The canonical media types of the enabled formats
     */
    public function getMediaTypes(): array
    {
        return array_map(static fn (string $format): string => self::MEDIA_TYPES[$format][0], $this->formats);
    }
}
