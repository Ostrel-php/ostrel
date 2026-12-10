<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\OpenApi;

use Ostrel\OpenApi\ConstraintTranslator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints as Assert;

final class ConstraintTranslatorTest extends TestCase
{
    /**
     * @return iterable<string, array{array<string, mixed>, Constraint, array<string, mixed>}>
     */
    public static function constraintProvider(): iterable
    {
        $string = ['type' => 'string'];
        $integer = ['type' => 'integer'];
        $array = ['type' => 'array', 'items' => ['type' => 'string']];

        yield 'NotBlank on an array' => [$array, new Assert\NotBlank(), [...$array, 'minItems' => 1]];
        yield 'Length counting bytes' => [$string, new Assert\Length(max: 5, countUnit: Assert\Length::COUNT_BYTES), $string];
        yield 'Length with a normalizer keeps its minimum only' => [$string, new Assert\Length(min: 2, max: 5, normalizer: 'trim'), [...$string, 'minLength' => 2]];
        yield 'Count' => [$array, new Assert\Count(min: 1, max: 3), [...$array, 'minItems' => 1, 'maxItems' => 3]];
        yield 'Range of dates' => [$string, new Assert\Range(min: 'now'), $string];
        yield 'Range with a property path' => [$integer, new Assert\Range(minPropertyPath: 'min', max: 10), [...$integer, 'maximum' => 10]];
        yield 'GreaterThanOrEqual' => [$integer, new Assert\GreaterThanOrEqual(3), [...$integer, 'minimum' => 3]];
        yield 'LessThan' => [$integer, new Assert\LessThan(3), [...$integer, 'exclusiveMaximum' => 3]];
        yield 'NegativeOrZero' => [$integer, new Assert\NegativeOrZero(), [...$integer, 'maximum' => 0]];
        yield 'Comparison with a property path' => [$integer, new Assert\GreaterThan(propertyPath: 'min'), $integer];
        yield 'Comparison on a string' => [$string, new Assert\GreaterThan(3), $string];
        yield 'Choice not matching' => [$string, new Assert\Choice(choices: ['a'], match: false), [...$string, 'not' => ['enum' => ['a']]]];
        yield 'Choice multiple' => [$array, new Assert\Choice(choices: ['a', 'b'], multiple: true, max: 2), ['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['a', 'b']], 'maxItems' => 2]];
        yield 'Choice not strict' => [$string, new Assert\Choice(choices: ['1'], strict: false), $string];
        yield 'Regex not matching' => [$string, new Assert\Regex(pattern: '/^a/', match: false), [...$string, 'pattern' => '^(?:((?!^a).)*)$']];
        yield 'Regex with modifiers' => [$string, new Assert\Regex(pattern: '/^a$/i'), $string];
        yield 'Url' => [$string, new Assert\Url(requireTld: true), [...$string, 'format' => 'uri']];
        yield 'Url with a relative protocol' => [$string, new Assert\Url(relativeProtocol: true, requireTld: true), $string];
        yield 'Uuid' => [$string, new Assert\Uuid(), [...$string, 'format' => 'uuid']];
        yield 'Uuid not strict' => [$string, new Assert\Uuid(strict: false), $string];
        yield 'Hostname' => [$string, new Assert\Hostname(), [...$string, 'format' => 'hostname']];
        yield 'Date' => [$string, new Assert\Date(), [...$string, 'format' => 'date']];
        yield 'RFC 3339 DateTime' => [$string, new Assert\DateTime(format: \DateTimeInterface::RFC3339), [...$string, 'format' => 'date-time']];
        yield 'Time' => [$string, new Assert\Time(), $string];
        yield 'Ip v4' => [$string, new Assert\Ip(), [...$string, 'format' => 'ipv4']];
        yield 'Ip v6 public' => [$string, new Assert\Ip(version: Assert\Ip::V6_ONLY_PUBLIC), [...$string, 'format' => 'ipv6']];
        yield 'Ip all' => [$string, new Assert\Ip(version: Assert\Ip::ALL), [...$string, 'anyOf' => [['format' => 'ipv4'], ['format' => 'ipv6']]]];
        yield 'Email on an integer' => [$integer, new Assert\Email(), $integer];
    }

    /**
     * @param array<string, mixed> $schema
     * @param array<string, mixed> $expected
     */
    #[DataProvider('constraintProvider')]
    public function testConstraint(array $schema, Constraint $constraint, array $expected): void
    {
        self::assertSame($expected, new ConstraintTranslator()->apply($schema, [$constraint])[0]);
    }

    public function testStrictestBoundIsKept(): void
    {
        [$schema] = new ConstraintTranslator()->apply(['type' => 'integer'], [new Assert\Range(min: 1, max: 100), new Assert\Positive(), new Assert\LessThanOrEqual(50)]);

        self::assertSame(['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'exclusiveMinimum' => 0], $schema);
    }

    public function testRequiredAndNullable(): void
    {
        $translator = new ConstraintTranslator();

        self::assertSame([['type' => 'string', 'minLength' => 1], true, true], $translator->apply(['type' => 'string'], [new Assert\NotBlank()]));
        self::assertSame([['type' => 'string', 'minLength' => 1], false, false], $translator->apply(['type' => 'string'], [new Assert\NotBlank(allowNull: true)]));
        self::assertSame([['type' => 'string'], true, true], $translator->apply(['type' => 'string'], [new Assert\NotNull()]));
        self::assertSame([['type' => 'string'], false, false], $translator->apply(['type' => 'string'], []));
    }
}
