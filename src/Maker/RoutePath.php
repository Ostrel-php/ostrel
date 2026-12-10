<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Maker;

use Symfony\Bundle\MakerBundle\Str;

/**
 * @internal
 */
final class RoutePath
{
    /**
     * The path of a resource: "Admin\BookReview" gives "/admin/book-review".
     */
    public static function of(string $name): string
    {
        return '/'.implode('/', array_map(Str::asCommand(...), explode('\\', $name)));
    }

    /**
     * The PHP code of a path, without doubling backslashes when they are not ambiguous: '/{id<\d+>}'.
     */
    public static function code(string $path): string
    {
        return 1 === preg_match("/'|\\\\\\\\|\\\\$/D", $path) ? var_export($path, true) : "'".$path."'";
    }
}
