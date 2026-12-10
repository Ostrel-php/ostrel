<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Fixtures\Controller;

use Ostrel\Attribute\Get;
use Ostrel\Tests\Fixtures\Error\DiscontinuedProduct;
use Ostrel\Tests\Fixtures\Error\MappedProblem;
use Ostrel\Tests\Fixtures\Error\OutOfStock;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/errors')]
final class ProblemController
{
    #[Get('/out-of-stock')]
    public function outOfStock(): never
    {
        throw new OutOfStock('B-42', alternatives: ['B-43', 'B-44']);
    }

    #[Get('/out-of-stock-instance')]
    public function outOfStockWithInstance(): never
    {
        throw new OutOfStock('B-42', '/orders/42');
    }

    #[Get('/discontinued')]
    public function discontinued(): never
    {
        throw new DiscontinuedProduct('B-42');
    }

    #[Get('/mapped')]
    public function mapped(): never
    {
        throw new MappedProblem('Mapped.');
    }

    #[Get('/runtime')]
    public function runtime(): never
    {
        throw new \RuntimeException('Internal secret.');
    }

    #[Get('/not-found')]
    public function notFound(): never
    {
        throw new NotFoundHttpException('Internal resolver details.');
    }

    #[Route('/symfony', methods: ['GET'])]
    public function symfony(): never
    {
        throw new \RuntimeException('Internal secret.');
    }
}
