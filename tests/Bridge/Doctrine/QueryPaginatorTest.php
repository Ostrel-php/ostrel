<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Bridge\Doctrine;

use Composer\InstalledVersions;
use Doctrine\ORM\QueryBuilder;
use Ostrel\Bridge\Doctrine\QueryPaginator;
use Ostrel\Pagination\Page;
use Ostrel\Pagination\Pagination;
use Ostrel\Sorting\Sort;
use Ostrel\Sorting\SortField;
use Ostrel\Tests\Fixtures\Doctrine\Author;
use Ostrel\Tests\Fixtures\Doctrine\Edition;
use Ostrel\Tests\Fixtures\Doctrine\Novel;
use Ostrel\Tests\Fixtures\Doctrine\NovelView;

final class QueryPaginatorTest extends DoctrineTestCase
{
    private QueryPaginator $paginator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->paginator = self::bridge()->queryPaginator;
    }

    public function testPageOfOutputDtos(): void
    {
        $page = $this->paginator->paginate($this->novels(), new Pagination(2, 2), map: NovelView::class);

        self::assertEquals([new NovelView(3, 'Dune Messiah'), new NovelView(4, 'The Caves of Steel')], $page->items);
        self::assertSame(5, $page->totalItems);
        self::assertSame(3, $page->totalPages());
    }

    public function testPageOfEntities(): void
    {
        $page = $this->paginator->paginate($this->novels(), new Pagination(1, 1));

        self::assertInstanceOf(Novel::class, $page->items[0]);
    }

    public function testPageAfterTheLastOneIsEmpty(): void
    {
        $page = $this->paginator->paginate($this->novels(), new Pagination(9, 2), map: NovelView::class);

        self::assertSame([], $page->items);
        self::assertSame(5, $page->totalItems);
    }

    public function testWithoutCount(): void
    {
        self::assertNull($this->paginator->paginate($this->novels(), new Pagination(1, 2), count: false)->totalItems);
    }

    public function testSort(): void
    {
        self::assertSame([5, 3, 1, 4, 2], $this->ids($this->novels(), new Sort(new SortField('year', \SortDirection::Descending))));
        self::assertSame([3, 2, 1], $this->ids($this->novels()->where('n.id < 4'), new Sort(new SortField('id', \SortDirection::Descending))));
    }

    public function testEqualValuesAreSortedByIdentifier(): void
    {
        $query = $this->novels()->join('n.author', 'a');
        $sort = new Sort(new SortField('author'));

        $ids = [];
        foreach ([1, 2, 3] as $page) {
            $ids = [...$ids, ...$this->ids($query, $sort, new Pagination($page, 2), ['author' => 'a.name'])];
        }

        self::assertSame([2, 4, 1, 3, 5], $ids);
    }

    public function testOrderOfTheQueryComesFirst(): void
    {
        $query = $this->novels()->join('n.author', 'a')->orderBy('a.name', \SortDirection::Descending);

        self::assertSame([5, 3, 1, 4, 2], $this->ids($query, new Sort(new SortField('year', \SortDirection::Descending))));
    }

    /**
     * Novels have several reviews: the rows are more numerous than the items.
     */
    public function testJoinedCollectionDoesNotChangeThePageSize(): void
    {
        $query = $this->novels()->leftJoin('n.reviews', 'r')->addSelect('r');
        $page = $this->paginator->paginate($query, new Pagination(1, 2));

        self::assertSame(5, $page->totalItems);
        self::assertCount(2, $page->items);
        self::assertInstanceOf(Novel::class, $page->items[0]);
        self::assertCount(3, $page->items[0]->reviews);
        self::assertSame([3, 4], $this->ids($query, pagination: new Pagination(2, 2)));
    }

    public function testQueryIsLeftUnchanged(): void
    {
        $query = $this->novels();
        $dql = $query->getDQL();
        $this->paginator->paginate($query, new Pagination(1, 2), new Sort(new SortField('year')));

        self::assertSame($dql, $query->getDQL());
        self::assertNull($query->getMaxResults());
    }

    public function testSeveralRootEntitiesAreRefused(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The query must have a single root entity, 2 found.');

        $this->paginator->paginate($this->novels()->from(Author::class, 'a'), new Pagination());
    }

    public function testCompositeIdentifierIsRefused(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('must have a single identifier');

        $this->paginator->paginate($this->entityManager->createQueryBuilder()->select('e')->from(Edition::class, 'e'), new Pagination());
    }

    public function testScalarResultsCannotBeMapped(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The query must only select entities to map them');

        $this->paginator->paginate($this->novels()->addSelect('n.title'), new Pagination(), map: NovelView::class);
    }

    public function testRootEntityMustBeSelected(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The query must select its root entity "n" to be counted: select it, or pass "count: false"');

        $this->paginator->paginate($this->novels()->select('n.id', 'n.title'), new Pagination());
    }

    public function testQueryWithoutRootEntityIsPaginatedWithoutCount(): void
    {
        // Before 3.8, OffsetPaginator always counts
        if (version_compare(InstalledVersions::getVersion('doctrine/orm') ?? '0', '3.8.0', '<')) {
            self::markTestSkipped('Doctrine ORM 3.8 or later is needed.');
        }

        $scalars = $this->paginator->paginate($this->novels()->select('n.id', 'n.title'), new Pagination(1, 2), count: false);
        $views = $this->paginator->paginate($this->novels()->select('NEW '.NovelView::class.'(n.id, n.title)'), new Pagination(1, 2), count: false);

        self::assertSame([['id' => 1, 'title' => 'Dune'], ['id' => 2, 'title' => 'Foundation']], $scalars->items);
        self::assertEquals([new NovelView(1, 'Dune'), new NovelView(2, 'Foundation')], $views->items);
        self::assertNull($views->totalItems);
    }

    private function novels(): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()->select('n')->from(Novel::class, 'n');
    }

    /**
     * @param array<string, string> $sortFields
     *
     * @return list<int>
     */
    private function ids(QueryBuilder $query, ?Sort $sort = null, Pagination $pagination = new Pagination(), array $sortFields = []): array
    {
        /** @var Page<NovelView> $page */
        $page = $this->paginator->paginate($query, $pagination, $sort, NovelView::class, $sortFields);

        return array_map(static fn (NovelView $novel): int => $novel->id, $page->items);
    }
}
