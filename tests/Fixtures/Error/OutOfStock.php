<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Fixtures\Error;

use Ostrel\Attribute\Problem;

#[Problem(type: 'https://api.example.com/problems/out-of-stock', title: 'Out of stock', status: 409)]
class OutOfStock extends \DomainException
{
    /**
     * @param list<string> $alternatives
     */
    public function __construct(
        public readonly string $sku,
        public readonly ?string $instance = null,
        public readonly array $alternatives = [],
    ) {
        parent::__construct(\sprintf('Product %s is out of stock.', $sku));
    }
}
