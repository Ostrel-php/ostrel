<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Fixtures\Handler;

use Ostrel\Tests\Fixtures\Dto\UpdateBook;
use Ostrel\Tests\Fixtures\PartialUpdate\StoredBook;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\ObjectMapper\ObjectMapperInterface;

final readonly class UpdateBookHandler
{
    public function __construct(
        private ObjectMapperInterface $objectMapper,
    ) {
    }

    public function __invoke(int $id, #[MapRequestPayload] UpdateBook $input): StoredBook
    {
        return $this->objectMapper->map($input, new StoredBook('Dune', 'Book one'));
    }
}
