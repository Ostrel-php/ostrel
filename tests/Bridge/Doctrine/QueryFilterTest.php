<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Bridge\Doctrine;

use Doctrine\ORM\QueryBuilder;
use Ostrel\Bridge\Doctrine\FilterBy;
use Ostrel\Bridge\Doctrine\FilterOperator;
use Ostrel\Tests\Fixtures\Doctrine\Novel;
use Ostrel\Tests\Fixtures\Doctrine\NovelFilter;
use Ostrel\Tests\Fixtures\Doctrine\NovelGenre;
use Ostrel\Tests\Fixtures\Doctrine\YearRange;
use PHPUnit\Framework\Attributes\DataProvider;

final class QueryFilterTest extends DoctrineTestCase
{
    private const int TOO_LARGE = 99999999999;

    /**
     * @return iterable<string, array{NovelFilter, list<int>}>
     */
    public static function filterProvider(): iterable
    {
        yield 'no value' => [new NovelFilter(), [1, 2, 3, 4, 5]];
        yield 'equality' => [new NovelFilter(title: 'Dune'), [1]];
        yield 'equality is case sensitive' => [new NovelFilter(title: 'dune'), []];
        yield 'empty text with equality' => [new NovelFilter(title: ''), []];
        yield 'contains, whatever the case' => [new NovelFilter(contains: 'DUNE'), [1, 3]];
        yield 'contains in the middle' => [new NovelFilter(contains: 'caves of'), [4]];
        yield 'empty text with contains' => [new NovelFilter(contains: ''), [1, 2, 3, 4, 5]];
        yield 'starts with' => [new NovelFilter(startsWith: 'the'), [4]];
        yield 'percent sign is not a wildcard' => [new NovelFilter(contains: '0%'), [5]];
        yield 'percent sign alone' => [new NovelFilter(contains: '%'), [5]];
        yield 'underscore is not a wildcard' => [new NovelFilter(contains: 'D_ne'), []];
        yield 'escape character' => [new NovelFilter(contains: '!'), []];
        yield 'list' => [new NovelFilter(id: [1, 4]), [1, 4]];
        yield 'enum' => [new NovelFilter(genre: NovelGenre::Crime), [4]];
        yield 'list of enums' => [new NovelFilter(genres: [NovelGenre::Crime, NovelGenre::ScienceFiction]), [1, 2, 3, 4, 5]];
        yield 'nested object' => [new NovelFilter(year: new YearRange(gte: 1954, lt: 1969)), [1, 4]];
        yield 'strict and inclusive bounds' => [new NovelFilter(year: new YearRange(gt: 1951, lte: 1965)), [1, 4]];
        yield 'association' => [new NovelFilter(author: 2), [2, 4]];
        yield 'joined field' => [new NovelFilter(authorName: 'Asimov'), [2, 4]];
        yield 'immutable date on a mutable field' => [new NovelFilter(addedAt: new \DateTimeImmutable('2026-03-01')), [5]];
        yield 'several properties' => [new NovelFilter(contains: 'dune', year: new YearRange(gt: 1965)), [3]];
        yield 'property left to the application' => [new NovelFilter(search: 'anything'), [1, 2, 3, 4, 5]];

        // PostgreSQL refuses to compare these values
        yield 'integer out of range' => [new NovelFilter(exactYear: self::TOO_LARGE), []];
        yield 'list out of range' => [new NovelFilter(id: [self::TOO_LARGE]), []];
        yield 'list partly out of range' => [new NovelFilter(id: [self::TOO_LARGE, 2]), [2]];
        yield 'lower than a value over the range' => [new NovelFilter(year: new YearRange(lt: self::TOO_LARGE)), [1, 2, 3, 4, 5]];
        yield 'greater than a value over the range' => [new NovelFilter(year: new YearRange(gte: self::TOO_LARGE)), []];
        yield 'greater than a value under the range' => [new NovelFilter(year: new YearRange(gt: -self::TOO_LARGE)), [1, 2, 3, 4, 5]];
        yield 'association out of range' => [new NovelFilter(author: self::TOO_LARGE), []];
        yield 'null character' => [new NovelFilter(title: "Dune\0"), []];
        yield 'invalid UTF-8' => [new NovelFilter(contains: "\xff"), []];
    }

    /**
     * @param list<int> $expected
     */
    #[DataProvider('filterProvider')]
    public function testFilter(NovelFilter $filter, array $expected): void
    {
        $query = $this->novels();
        self::bridge()->queryFilter->apply($query, $filter);

        self::assertSame($expected, $query->getQuery()->getSingleColumnResult());
    }

    public function testConditionsOfTheQueryAreKept(): void
    {
        $query = $this->novels()->where('n.year > :filter_1')->setParameter('filter_1', 1960);
        self::bridge()->queryFilter->apply($query, new NovelFilter(contains: 'dune', authorName: 'Herbert'));
        $query->andWhere('n.id <> :id')->setParameter('id', 1);

        self::assertSame([3], $query->getQuery()->getSingleColumnResult());
    }

    /**
     * @return iterable<string, array{object, string}>
     */
    public static function invalidFilterProvider(): iterable
    {
        // Without a value: the mistake shows at the first request
        yield 'unknown field' => [new class {
            public ?string $unknown = null;
        }, 'applies to "unknown", which is not a field of the query'];
        yield 'unknown alias' => [new class {
            #[FilterBy(field: 'x.name')]
            public ?string $name = null;
        }, 'applies to "x.name", which is not a field of the query'];
        yield 'unknown field of a join' => [new class {
            #[FilterBy(field: 'a.unknown')]
            public ?string $name = null;
        }, 'applies to "a.unknown", which is not a field of the query'];
        yield 'collection' => [new class {
            public ?int $reviews = null;
        }, 'applies to "reviews", which is not a field of the query'];
        yield 'JSON' => [new class {
            public ?string $tags = null;
        }, 'whose type "json" cannot be compared'];
        yield 'text operator on a number' => [new class {
            #[FilterBy(FilterOperator::Contains)]
            public int $year = 1965;
        }, 'must be a string to use the operator "Contains", int given'];
        yield 'comparison with a list' => [new class {
            /** @var list<int> */
            #[FilterBy(FilterOperator::LessThan)]
            public array $year = [1965];
        }, 'is a list, which the operator "LessThan" does not support'];
    }

    #[DataProvider('invalidFilterProvider')]
    public function testInvalidFilter(object $filter, string $message): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage($message);

        self::bridge()->queryFilter->apply($this->novels(), $filter);
    }

    private function novels(): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()->select('n.id')->from(Novel::class, 'n')->join('n.author', 'a')->orderBy('n.id');
    }
}
