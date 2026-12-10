<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\DependencyInjection\Compiler;

use Ostrel\DependencyInjection\Compiler\DtoRoutePass;
use Ostrel\DependencyInjection\HttpMethodRouteConfigurator;
use Ostrel\Routing\DtoRouteLoader;
use Ostrel\Tests\Fixtures\DtoRoutePass\Dto;
use Ostrel\Tests\Fixtures\DtoRoutePass\HandlerWithoutDto;
use Ostrel\Tests\Fixtures\DtoRoutePass\NotInvokableHandler;
use Ostrel\Tests\Fixtures\DtoRoutePass\RoutedHandler;
use Ostrel\Tests\Fixtures\DtoRoutePass\ValidHandler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\LogicException;

/**
 * The fixture DTO declares a route handled by the service HandlerWithoutDto::class,
 * whose class changes from one test to another.
 */
final class DtoRoutePassTest extends TestCase
{
    public function testValidHandlerIsRegisteredAsAController(): void
    {
        $container = self::container(ValidHandler::class);

        (new DtoRoutePass())->process($container);

        self::assertTrue($container->getDefinition(HandlerWithoutDto::class)->hasTag('controller.service_arguments'));
        self::assertSame([Dto::class], $container->getDefinition(DtoRoutePass::LOADER_ID)->getArgument(0));
    }

    /**
     * @return iterable<string, array{class-string|null, string}>
     */
    public static function invalidHandlerProvider(): iterable
    {
        yield 'not a service' => [null, 'is not a service'];
        yield 'not invokable' => [NotInvokableHandler::class, 'must have a public "__invoke()" method'];
        yield 'declares routes' => [RoutedHandler::class, 'must not declare routes itself'];
        yield 'does not accept the DTO' => [HandlerWithoutDto::class, 'must have a parameter typed'];
    }

    /**
     * @param class-string|null $handlerClass
     */
    #[DataProvider('invalidHandlerProvider')]
    public function testInvalidHandlerIsRejected(?string $handlerClass, string $message): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($message);

        (new DtoRoutePass())->process(self::container($handlerClass));
    }

    /**
     * @param class-string|null $handlerClass
     */
    private static function container(?string $handlerClass): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->register(DtoRoutePass::LOADER_ID, DtoRouteLoader::class)->setArguments([[], 'test']);
        $container->register(Dto::class, Dto::class)->addResourceTag(HttpMethodRouteConfigurator::DTO_ROUTE_TAG);

        if (null !== $handlerClass) {
            $container->register(HandlerWithoutDto::class, $handlerClass);
        }

        return $container;
    }
}
