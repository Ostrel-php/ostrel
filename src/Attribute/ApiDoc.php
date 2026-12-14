<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Attribute;

/**
 * Completes the OpenAPI description of operations (ADR 0014).
 *
 * On a controller method, a controller class (all its operations) or a DTO
 * declaring routes. The method takes precedence over the class.
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD)]
final readonly class ApiDoc
{
    /**
     * @param string|null                    $summary     Short summary, the first paragraph of the PHPDoc when null
     * @param string|null                    $description Longer description, the following paragraphs of the PHPDoc when null
     * @param list<string>|null              $tags        Tags grouping the operation, the short name of the controller or DTO when null
     * @param bool|null                      $deprecated  Whether the operation is deprecated, from the "@deprecated" PHPDoc tag when null
     * @param list<class-string<\Throwable>> $problems    Exceptions the operation may answer with, described from their #[Problem]
     * @param bool|null                      $hidden      Whether the operation is left out of the document, such as an internal route
     */
    public function __construct(
        public ?string $summary = null,
        public ?string $description = null,
        public ?array $tags = null,
        public ?bool $deprecated = null,
        public array $problems = [],
        public ?bool $hidden = null,
    ) {
    }
}
