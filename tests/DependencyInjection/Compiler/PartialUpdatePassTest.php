<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\DependencyInjection\Compiler;

use Ostrel\DependencyInjection\Compiler\PartialUpdatePass;
use Ostrel\DependencyInjection\HttpMethodRouteConfigurator;
use Ostrel\Tests\Fixtures\Dto\UpdateBook;
use Ostrel\Tests\Fixtures\PartialUpdate\ConstructedController;
use Ostrel\Tests\Fixtures\PartialUpdate\NotBlankController;
use Ostrel\Tests\Fixtures\PartialUpdate\NotNullBook;
use Ostrel\Tests\Fixtures\PartialUpdate\OtherGroupController;
use Ostrel\Tests\Fixtures\PartialUpdate\PutController;
use Ostrel\Tests\Fixtures\PartialUpdate\ReadonlyController;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\LogicException;

final class PartialUpdatePassTest extends TestCase
{
    public function testReadonlyPropertyNotSetByTheConstructorIsRejected(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('ReadonlyBook::$title", mapped by the #[Patch] route of "'.ReadonlyController::class.'::update()", is readonly');

        self::process(controller: ReadonlyController::class);
    }

    public function testNotBlankOnAnInvokableControllerIsRejected(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Use "NotBlank(allowNull: true)"');

        self::process(controller: NotBlankController::class);
    }

    public function testNotNullOnTheDtoOfAHandlerIsRejected(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Remove "NotNull"');

        self::process(dto: NotNullBook::class);
    }

    /**
     * @return iterable<string, array{class-string|null, class-string|null}>
     */
    public static function acceptedProvider(): iterable
    {
        yield 'properties without a default value' => [null, UpdateBook::class];
        yield 'DTO initialized by its constructor' => [ConstructedController::class, null];
        yield 'constraint in a group that is not validated' => [OtherGroupController::class, null];
        yield 'route that is not a partial update' => [PutController::class, null];
    }

    /**
     * @param class-string|null $controller
     * @param class-string|null $dto
     */
    #[DataProvider('acceptedProvider')]
    public function testAccepted(?string $controller, ?string $dto): void
    {
        $this->expectNotToPerformAssertions();

        self::process($controller, $dto);
    }

    /**
     * @param class-string|null $controller
     * @param class-string|null $dto
     */
    private static function process(?string $controller = null, ?string $dto = null): void
    {
        $container = new ContainerBuilder();
        if (null !== $controller) {
            $container->register($controller, $controller)->addTag('controller.service_arguments');
        }
        if (null !== $dto) {
            $container->register($dto, $dto)->addResourceTag(HttpMethodRouteConfigurator::DTO_ROUTE_TAG);
        }

        (new PartialUpdatePass())->process($container);
    }
}
