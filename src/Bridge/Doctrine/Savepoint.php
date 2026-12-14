<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Bridge\Doctrine;

use Doctrine\DBAL\Connection;

/**
 * Runs a query whose errors are caught, in a savepoint when a transaction is open.
 *
 * PostgreSQL aborts a transaction on the first error: without the savepoint,
 * every later query of the transaction would fail.
 *
 * @internal
 */
final class Savepoint
{
    private const string NAME = 'ostrel_checked_query';

    /**
     * @template T
     *
     * @param \Closure(): T $query
     *
     * @return T
     */
    public static function run(?Connection $connection, \Closure $query): mixed
    {
        if (null === $connection || !$connection->isTransactionActive()) {
            return $query();
        }

        $connection->createSavepoint(self::NAME);
        try {
            $result = $query();
        } catch (\Throwable $exception) {
            $connection->rollbackSavepoint(self::NAME);

            throw $exception;
        }
        $connection->releaseSavepoint(self::NAME);

        return $result;
    }
}
