<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\DependencyInjection\Compiler;

use Ostrel\DependencyInjection\Compiler\ReservedParametersPass;
use Ostrel\DependencyInjection\HttpMethodRouteConfigurator;
use Ostrel\Tests\Fixtures\Controller\ListController;
use Ostrel\Tests\Fixtures\ReservedParameters\CursorFilterController;
use Ostrel\Tests\Fixtures\ReservedParameters\KeyedFilterController;
use Ostrel\Tests\Fixtures\ReservedParameters\PageFilterController;
use Ostrel\Tests\Fixtures\ReservedParameters\ReservedDto;
use Ostrel\Tests\Fixtures\ReservedParameters\ReservedFilterController;
use Ostrel\Tests\Fixtures\ReservedParameters\SerializedNameFilterController;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\LogicException;

final class ReservedParametersPassTest extends TestCase
{
    public function testFilterOfAControllerDeclaringAReservedParameterIsRejected(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('declares "page", reserved for pagination and sorting');

        (new ReservedParametersPass())->process(self::container(controller: ReservedFilterController::class));
    }

    public function testDtoCarryingTheRouteIsChecked(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('declares "sort", reserved for pagination and sorting');

        (new ReservedParametersPass())->process(self::container(dto: ReservedDto::class));
    }

    public function testConfiguredNamesAreChecked(): void
    {
        $container = self::container(controller: ReservedFilterController::class);
        $container->setParameter(ReservedParametersPass::PARAMETER, ['p', 'size', 'author']);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('declares "author"');

        (new ReservedParametersPass())->process($container);
    }

    /**
     * "page" is read from the query string; "sort" is renamed "p", so it does not conflict.
     */
    public function testSerializedNamesAreChecked(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('declares "page", reserved for pagination and sorting');

        (new ReservedParametersPass())->process(self::container(controller: SerializedNameFilterController::class));
    }

    public function testCursorIsReservedOnCursorRoutes(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('declares "cursor", reserved for pagination and sorting');

        (new ReservedParametersPass())->process(self::container(controller: CursorFilterController::class));
    }

    public function testCursorIsFreeOnOtherRoutes(): void
    {
        $this->expectNotToPerformAssertions();

        (new ReservedParametersPass())->process(self::container(controller: PageFilterController::class));
    }

    public function testFilterMappedUnderAKeyIsAccepted(): void
    {
        $this->expectNotToPerformAssertions();

        (new ReservedParametersPass())->process(self::container(controller: KeyedFilterController::class));
    }

    public function testValidControllerIsAccepted(): void
    {
        $this->expectNotToPerformAssertions();

        (new ReservedParametersPass())->process(self::container(controller: ListController::class));
    }

    /**
     * @param class-string|null $controller
     * @param class-string|null $dto
     */
    private static function container(?string $controller = null, ?string $dto = null): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter(ReservedParametersPass::PARAMETER, ['page', 'itemsPerPage', 'sort']);
        $container->setParameter(ReservedParametersPass::CURSOR_PARAMETER, 'cursor');

        if (null !== $controller) {
            $container->register($controller, $controller)->addTag('controller.service_arguments');
        }
        if (null !== $dto) {
            $container->register($dto, $dto)->addResourceTag(HttpMethodRouteConfigurator::DTO_ROUTE_TAG);
        }

        return $container;
    }
}
