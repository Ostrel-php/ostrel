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
        return new \DateTimeImmutable($date, new \DateTimeZone('UTC'));
    }
}
