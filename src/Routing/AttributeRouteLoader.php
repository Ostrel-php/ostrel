<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Routing;

use Symfony\Component\Routing\Loader\AttributeRouteControllerLoader;

/**
 * The attribute route loader of Symfony, applying #[ApiVersion] (ADR 0023).
 *
 * Replaces the "routing.loader.attribute" service.
 *
 * @internal
 */
final class AttributeRouteLoader extends AttributeRouteControllerLoader
{
    use ApiVersionedRoutes;

    /**
     * @param string $apiVersionPrefix Path prefix of a version, such as "/v{version}"
     */
    public function __construct(
        ?string $env = null,
        private readonly string $apiVersionPrefix = ApiVersioning::DEFAULT_PREFIX,
    ) {
        parent::__construct($env);
    }
}
