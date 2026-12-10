<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Fixtures;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;

/**
 * A temporary database on the server of the development environment.
 */
final readonly class TestDatabase
{
    private function __construct(
        private Connection $server,
        private string $name,
        public string $url,
    ) {
    }

    public static function create(): self
    {
        $url = getenv('DATABASE_URL');
        if (!\is_string($url) || '' === $url) {
            throw new \LogicException('The Doctrine tests need a database: run them with Docker Compose.');
        }

        $name = 'ostrel_'.bin2hex(random_bytes(4));
        $server = DriverManager::getConnection((new DsnParser(['postgresql' => 'pdo_pgsql']))->parse($url));
        $server->executeStatement('CREATE DATABASE '.$name);

        return new self($server, $name, (string) preg_replace('#/[^/?]+(\?|$)#', '/'.$name.'$1', $url));
    }

    public function drop(): void
    {
        $this->server->executeStatement(\sprintf('DROP DATABASE IF EXISTS %s WITH (FORCE)', $this->name));
        $this->server->close();
    }
}
