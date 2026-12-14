<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Bridge\Doctrine;

use Doctrine\ORM\QueryBuilder;
use Ostrel\Bridge\Doctrine\QueryPaginator;
use Ostrel\Pagination\CursorPage;
use Ostrel\Pagination\CursorPagination;
use Ostrel\Sorting\Sort;
use Ostrel\Sorting\SortField;
use Ostrel\Tests\Fixtures\Doctrine\Novel;
use Ostrel\Tests\Fixtures\Doctrine\NovelView;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

final class QueryPaginatorCursorTest extends DoctrineTestCase
{
    private QueryPaginator $paginator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->paginator = self::bridge()->queryPaginator;
    }

    public function testFirstPage(): void
    {
        $page = $this->paginator->paginateByCursor($this->novels(), new CursorPagination(itemsPerPage: 2), map: NovelView::class);

        self::assertEquals([new NovelView(1, 'Dune'), new NovelView(2, 'Foundation')], $page->items);
        self::assertNotNull($page->next);
        self::assertNull($page->previous);
    }

    public function testPagesFollowEachOther(): void
    {
        $sort = new Sort(new SortField('year', \SortDirection::Descending));

        [$ids, $pages] = $this->walk($this->novels(), $sort);

        self::assertSame([5, 3, 1, 4, 2], $ids);
        self::assertNull($pages[2]->next);
        self::assertNotNull($pages[2]->previous);
    }

    public function testPreviousCursorGoesBack(): void
    {
        [, $pages] = $this->walk($this->novels());

        self::assertNotNull($pages[2]->previous);
        $previous = $this->paginator->paginateByCursor($this->novels(), new CursorPagination($pages[2]->previous, 2), map: NovelView::class);

        self::assertSame([3, 4], self::ids($previous));
        self::assertNotNull($previous->previous);
        self::assertNotNull($previous->next);
    }

    public function testSortOnAJoinedField(): void
    {
        [$ids] = $this->walk($this->novels()->join('n.author', 'a'), new Sort(new SortField('author')), ['author' => 'a.name']);

        self::assertSame([2, 4, 1, 3, 5], $ids);
    }

    /**
     * Novels have several reviews: the rows are more numerous than the items.
     */
    public function testJoinedCollectionDoesNotChangeThePageSize(): void
    {
        $page = $this->paginator->paginateByCursor($this->novels()->leftJoin('n.reviews', 'r')->addSelect('r'), new CursorPagination(itemsPerPage: 2));

        self::assertCount(2, $page->items);
        self::assertInstanceOf(Novel::class, $page->items[0]);
        self::assertCount(3, $page->items[0]->reviews);
    }

    public function testCursorOfAnotherSortIsRefused(): void
    {
        $page = $this->paginator->paginateByCursor($this->novels(), new CursorPagination(itemsPerPage: 2));
        self::assertNotNull($page->next);

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('The cursor is invalid, or was built for another sort.');

        $this->paginator->paginateByCursor($this->novels(), new CursorPagination($page->next, 2), new Sort(new SortField('year')));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidCursors(): iterable
    {
        yield 'not Base64' => ['%%%'];
        yield 'not JSON' => [base64_encode('cursor')];
        yield 'no order' => [base64_encode('{"position":"e30"}')];
        yield 'invalid position' => [self::encode(['order' => 'x', 'position' => '%%%'])];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidCursors')]
    public function testInvalidCursorIsRefused(string $cursor): void
    {
        $this->expectException(BadRequestHttpException::class);

        $this->paginator->paginateByCursor($this->novels(), new CursorPagination($cursor, 2));
    }

    public function testTamperedPositionOnlyMoves(): void
    {
        $page = $this->paginator->paginateByCursor($this->novels(), new CursorPagination(itemsPerPage: 2));
        self::assertNotNull($page->next);
        /** @var array{order: string, position: string} $cursor */
        $cursor = json_decode(base64_decode(strtr($page->next, '-_', '+/')), true);
        /** @var array<string, scalar> $position */
        $position = json_decode(base64_decode(strtr($cursor['position'], '-_', '+/')), true);
        $position = array_map(static fn (mixed $value): mixed => 2 === $value ? 3 : $value, $position);
        $tampered = self::encode(['order' => $cursor['order'], 'position' => rtrim(strtr(base64_encode((string) json_encode($position)), '+/', '-_'), '=')]);

        self::assertSame([4, 5], self::ids($this->paginator->paginateByCursor($this->novels(), new CursorPagination($tampered, 2), map: NovelView::class)));
    }

    public function testPositionRefusedByTheDatabaseIsABadRequest(): void
    {
        $page = $this->paginator->paginateByCursor($this->novels(), new CursorPagination(itemsPerPage: 2));
        self::assertNotNull($page->next);
        /** @var array{order: string, position: string} $cursor */
        $cursor = json_decode(base64_decode(strtr($page->next, '-_', '+/')), true);
        /** @var array<string, scalar> $position */
        $position = json_decode(base64_decode(strtr($cursor['position'], '-_', '+/')), true);
        $position = array_map(static fn (mixed $value): mixed => \is_int($value) ? 'abc' : $value, $position);
        $tampered = self::encode(['order' => $cursor['order'], 'position' => rtrim(strtr(base64_encode((string) json_encode($position)), '+/', '-_'), '=')]);

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('The cursor is invalid, or was built for another sort.');

        $this->paginator->paginateByCursor($this->novels(), new CursorPagination($tampered, 2));
    }

    public function testOpenTransactionStaysUsableAfterARefusedPosition(): void
    {
        $page = $this->paginator->paginateByCursor($this->novels(), new CursorPagination(itemsPerPage: 2));
        self::assertNotNull($page->next);
        /** @var array{order: string, position: string} $cursor */
        $cursor = json_decode(base64_decode(strtr($page->next, '-_', '+/')), true);
        /** @var array<string, scalar> $position */
        $position = json_decode(base64_decode(strtr($cursor['position'], '-_', '+/')), true);
        $tampered = self::encode(['order' => $cursor['order'], 'position' => rtrim(strtr(base64_encode((string) json_encode(array_map(static fn (mixed $value): mixed => \is_int($value) ? 'abc' : $value, $position))), '+/', '-_'), '=')]);

        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();
        try {
            try {
                $this->paginator->paginateByCursor($this->novels(), new CursorPagination($tampered, 2));
                self::fail('The tampered cursor must be refused.');
            } catch (BadRequestHttpException) {
            }
            self::assertSame(1, $connection->fetchOne('SELECT 1'));
        } finally {
            $connection->rollBack();
        }
    }

    public function testRootEntityMustBeSelected(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The query must select its root entity "n" to be paginated by cursor.');

        $this->paginator->paginateByCursor($this->novels()->select('n.id'), new CursorPagination());
    }

    public function testQueryIsLeftUnchanged(): void
    {
        $query = $this->novels();
        $dql = $query->getDQL();
        $this->paginator->paginateByCursor($query, new CursorPagination(itemsPerPage: 2), new Sort(new SortField('year')));

        self::assertSame($dql, $query->getDQL());
    }

    private function novels(): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()->select('n')->from(Novel::class, 'n');
    }

    /**
     * Follows the next cursors from the first page.
     *
     * @param array<string, string> $sortFields
     *
     * @return array{list<int>, list<CursorPage<NovelView>>}
     */
    private function walk(QueryBuilder $query, ?Sort $sort = null, array $sortFields = []): array
    {
        $ids = [];
        $pages = [];
        $cursor = null;
        do {
            $page = $this->paginator->paginateByCursor($query, new CursorPagination($cursor, 2), $sort, NovelView::class, $sortFields);
            $pages[] = $page;
            $ids = [...$ids, ...self::ids($page)];
            $cursor = $page->next;
        } while (null !== $cursor && \count($pages) < 10);

        return [$ids, $pages];
    }

    /**
     * @param CursorPage<mixed> $page
     *
     * @return list<int>
     */
    private static function ids(CursorPage $page): array
    {
        return array_map(static fn (mixed $novel): int => $novel instanceof NovelView ? $novel->id : 0, $page->items);
    }

    /**
     * @param array<string, string> $cursor
     */
    private static function encode(array $cursor): string
    {
        return rtrim(strtr(base64_encode((string) json_encode($cursor)), '+/', '-_'), '=');
    }
}
