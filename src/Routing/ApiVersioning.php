<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Routing;

/**
 * Settings and helpers of API versioning (ADR 0023).
 *
 * @internal
 */
final class ApiVersioning
{
    /**
     * Route default holding the version of a versioned route.
     */
    public const string VERSION_DEFAULT = '_ostrel_api_version';

    public const string DEFAULT_PREFIX = '/v{version}';

    /**
     * The path prefix of a version, such as "/v2".
     */
    public static function prefix(string $prefix, string $version): string
    {
        return str_replace('{version}', $version, $prefix);
    }

    /**
     * The name of a route in a version, such as "books_show_v2".
     */
    public static function routeName(string $name, string $version): string
    {
        return $name.'_v'.$version;
    }

    /**
     * A date of the "versioning.deprecated" configuration, in UTC.
     */
    public static function date(string $date): \DateTimeImmutable
    {
        // A fixed date only: "now" or "+1 month" would change the headers on every request
        foreach (['!Y-m-d', \DateTimeInterface::RFC3339] as $format) {
            $parsed = \DateTimeImmutable::createFromFormat($format, $date, new \DateTimeZone('UTC'));
            $errors = \DateTimeImmutable::getLastErrors();
            if (false !== $parsed && (false === $errors || 0 === $errors['warning_count'] + $errors['error_count'])) {
                return $parsed;
            }
        }

        throw new \InvalidArgumentException(\sprintf('Invalid date "%s": use the "YYYY-MM-DD" format, or RFC 3339.', $date));
    }
}
