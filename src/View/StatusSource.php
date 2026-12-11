<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\View;

/**
 * What decided the status code of a response, shown in the profiler (ADR 0016).
 *
 * @internal
 */
enum StatusSource: string
{
    /**
     * Request attribute holding the source recorded by the view layer.
     */
    public const string ATTRIBUTE = '_ostrel_status_source';

    /** The "status" argument of the route. */
    case Route = 'route';

    /** The code of an explicit #[Serialize]. */
    case Serialize = 'serialize';

    /** The implicit 204 of a null result. */
    case NoContent = 'no_content';

    /** The default 200. */
    case Success = 'success';

    /** A response that the view layer did not build. */
    case Response = 'response';

    case Error = 'error';

    public function label(): string
    {
        return match ($this) {
            self::Route => '"status" argument of the route',
            self::Serialize => 'Code of the #[Serialize] attribute',
            self::NoContent => 'Implicit 204 of a null result',
            self::Success => 'Default 200',
            self::Response => 'Response returned by the controller or set by a listener',
            self::Error => 'Error',
        };
    }
}
