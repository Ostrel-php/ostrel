<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\DependencyInjection;

use Ostrel\Attribute\HttpMethodRoute;
use Ostrel\DependencyInjection\HttpMethodRouteConfigurator;
use Ostrel\Tests\Fixtures\Controller\PingController;
use Ostrel\Tests\Fixtures\DtoRoutePass\ControllerWithHandler;
use Ostrel\Tests\Fixtures\DtoRoutePass\Dto;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\Compiler\AttributeAutoconfigurationPass;
use Symfony\Component\DependencyInjection\Compiler\ResolveInstanceofConditionalsPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\LogicException;
use Symfony\Component\Routing\Attribute\Route;

final class HttpMethodRouteConfiguratorTest extends TestCase
{
    public function testDtoIsExcludedAndNotTaggedAsAController(): void
    {
        $definition = self::autoconfigure(Dto::class);

        self::assertTrue($definition->hasTag('container.excluded'));
        self::assertTrue($definition->hasTag(HttpMethodRouteConfigurator::DTO_ROUTE_TAG));
        self::assertFalse($definition->hasTag('routing.controller'));
        self::assertFalse($definition->hasTag('controller.service_arguments'));
    }

    public function testControllerGetsTheSymfonyControllerTags(): void
    {
        $definition = self::autoconfigure(PingController::class);

        self::assertTrue($definition->hasTag('routing.controller'));
        self::assertTrue($definition->hasTag('controller.service_arguments'));
        self::assertFalse($definition->hasTag(HttpMethodRouteConfigurator::DTO_ROUTE_TAG));
    }

    public function testHandlerOnAControllerMethodIsRejected(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('is only allowed on an input DTO class');

        self::autoconfigure(ControllerWithHandler::class);
    }

    /**
     * Runs the autoconfiguration with both the Symfony configurator for Route
     * and the Ostrel one, as FrameworkBundle and OstrelBundle register them.
     *
     * @param class-string $class
     */
    private static function autoconfigure(string $class): \Symfony\Component\DependencyInjection\Definition
    {
        $container = new ContainerBuilder();
        $container->registerAttributeForAutoconfiguration(Route::class, static function (ChildDefinition $definition, Route $attribute, \ReflectionClass|\ReflectionMethod $reflector): void {
            $definition->addTag('controller.service_arguments')->addTag('routing.controller')->addTag('symfony.route_configurator');
        });
        $container->registerAttributeForAutoconfiguration(HttpMethodRoute::class, new HttpMethodRouteConfigurator());
        $container->register($class, $class)->setAutoconfigured(true);

        (new AttributeAutoconfigurationPass())->process($container);
        (new ResolveInstanceofConditionalsPass())->process($container);

        $definition = $container->getDefinition($class);
        self::assertFalse($definition->hasTag('symfony.route_configurator'), 'The Symfony configurator for Route must not run on Ostrel attributes.');

        return $definition;
    }
}
