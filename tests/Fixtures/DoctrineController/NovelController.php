<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Fixtures\DoctrineController;

use Ostrel\Attribute\Delete;
use Ostrel\Attribute\Get;
use Ostrel\Tests\Fixtures\Doctrine\Novel;
use Ostrel\Tests\Fixtures\Doctrine\NovelView;
use Ostrel\Tests\Fixtures\XmlMapping\Magazine;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/novels')]
final class NovelController
{
    #[Get('/{id:novel<\d+>}')]
    public function show(Novel $novel): NovelView
    {
        return new NovelView($novel->id, $novel->title);
    }

    #[Get('/by-title/{title:novel}')]
    public function byTitle(Novel $novel): NovelView
    {
        return new NovelView($novel->id, $novel->title);
    }

    #[Delete('/optional/{id}')]
    public function optional(?Novel $novel): void
    {
    }

    #[Get('/{novelId}/{year}/mapped')]
    public function mapped(#[MapEntity(mapping: ['novelId' => 'id', 'year' => 'year'])] Novel $novel): NovelView
    {
        return new NovelView($novel->id, $novel->title);
    }

    #[Get('/{novelId}/identified')]
    public function identified(#[MapEntity(id: 'novelId')] Novel $novel): NovelView
    {
        return new NovelView($novel->id, $novel->title);
    }

    #[Get('/magazine')]
    public function magazine(): Magazine
    {
        return new Magazine();
    }
}
