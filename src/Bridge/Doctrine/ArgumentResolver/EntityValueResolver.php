<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Bridge\Doctrine\ArgumentResolver;

use Doctrine\DBAL\Exception\DriverException;
use Ostrel\Attribute\HttpMethodRoute;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Decorates the Symfony resolver of entities on Ostrel routes: a value of the
 * path that the database refuses to compare identifies no entity (ADR 0019).
 *
 * @internal
 */
final readonly class EntityValueResolver implements ValueResolverInterface
{
    /**
     * SQLSTATE codes of PostgreSQL: number out of range, malformed value such as a UUID, invalid characters.
     */
    private const array INVALID_VALUES = ['22003', '22P02', '22021', '22P05'];

    public function __construct(
        private ValueResolverInterface $inner,
    ) {
    }

    /**
     * @return iterable<mixed>
     */
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        try {
            return $this->inner->resolve($request, $argument);
        } catch (DriverException $e) {
            if (!$request->attributes->has(HttpMethodRoute::STATUS_DEFAULT) || !\in_array($e->getSQLState(), self::INVALID_VALUES, true)) {
                throw $e;
            }
            if ($argument->isNullable()) {
                return [null];
            }

            throw new NotFoundHttpException(\sprintf('"%s" object not found.', $argument->getType()), $e);
        }
    }
}
