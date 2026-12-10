<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Bridge\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Ostrel\Tests\Fixtures\BridgeServices;
use Ostrel\Tests\Fixtures\Doctrine\Author;
use Ostrel\Tests\Fixtures\Doctrine\Novel;
use Ostrel\Tests\Fixtures\Doctrine\NovelGenre;
use Ostrel\Tests\Fixtures\TestDatabase;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Runs the bridge on a real database, created once per class.
 */
abstract class DoctrineTestCase extends KernelTestCase
{
    private static ?TestDatabase $database = null;

    protected EntityManagerInterface $entityManager;

    public static function tearDownAfterClass(): void
    {
        self::$database?->drop();
        self::$database = null;
        unset($_ENV['OSTREL_TEST_DATABASE_URL']);
    }

    protected function setUp(): void
    {
        if (null === self::$database) {
            self::createDatabase();
        }
        $this->entityManager = self::bootEntityManager();
    }

    protected static function bridge(): BridgeServices
    {
        $services = self::getContainer()->get(BridgeServices::class);
        self::assertInstanceOf(BridgeServices::class, $services);

        return $services;
    }

    /**
     * Not in setUpBeforeClass(): a kernel booted outside a test leaves its error handlers.
     */
    private static function createDatabase(): void
    {
        self::$database = TestDatabase::create();
        $_ENV['OSTREL_TEST_DATABASE_URL'] = self::$database->url;

        $entityManager = self::bootEntityManager();
        (new SchemaTool($entityManager))->createSchema($entityManager->getMetadataFactory()->getAllMetadata());

        $herbert = new Author(1, 'Herbert');
        $asimov = new Author(2, 'Asimov');
        foreach ([
            $herbert,
            $asimov,
            new Novel(1, 'Dune', 1965, $herbert, 3),
            new Novel(2, 'Foundation', 1951, $asimov, 2),
            new Novel(3, 'Dune Messiah', 1969, $herbert),
            new Novel(4, 'The Caves of Steel', 1954, $asimov, 1, NovelGenre::Crime),
            new Novel(5, '100% Dosadi', 1977, $herbert, 1, addedAt: new \DateTime('2026-06-01 00:00:00')),
        ] as $entity) {
            $entityManager->persist($entity);
        }
        $entityManager->flush();
        self::ensureKernelShutdown();
    }

    private static function bootEntityManager(): EntityManagerInterface
    {
        self::bootKernel(['environment' => 'doctrine']);
        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }
}
