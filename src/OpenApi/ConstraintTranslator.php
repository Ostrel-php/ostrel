<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\OpenApi;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Translates Symfony validation constraints into JSON Schema keywords (ADR 0014).
 *
 * A constraint is only translated when the keyword accepts exactly the same
 * values or more: the schema may be less strict than the validation, never
 * stricter. Other constraints are ignored.
 *
 * @internal
 */
final class ConstraintTranslator
{
    /**
     * @param array<string, mixed> $schema      Schema of the non-null type
     * @param list<Constraint>     $constraints
     *
     * @return array{array<string, mixed>, bool, bool} The schema, whether the value is required, whether null is rejected
     */
    public function apply(array $schema, array $constraints): array
    {
        $required = false;
        $notNull = false;

        foreach ($constraints as $constraint) {
            switch (true) {
                case $constraint instanceof Assert\NotBlank:
                    // An absent value is validated as null
                    $required = $required || !$constraint->allowNull;
                    $notNull = $notNull || !$constraint->allowNull;
                    $schema = self::tighten($schema, self::is($schema, 'array') ? 'minItems' : 'minLength', 1);
                    break;
                case $constraint instanceof Assert\NotNull:
                    $required = true;
                    $notNull = true;
                    break;
                case $constraint instanceof Assert\Length && self::is($schema, 'string') && Assert\Length::COUNT_CODEPOINTS === $constraint->countUnit:
                    $schema = self::tighten($schema, 'minLength', $constraint->min);
                    // A normalizer (such as trim) may shorten the value before validation
                    $schema = null === $constraint->normalizer ? self::tighten($schema, 'maxLength', $constraint->max) : $schema;
                    break;
                case $constraint instanceof Assert\Count && self::is($schema, 'array'):
                    $schema = self::tighten(self::tighten($schema, 'minItems', $constraint->min), 'maxItems', $constraint->max);
                    break;
                case $constraint instanceof Assert\Range && self::isNumeric($schema):
                    $schema = null === $constraint->minPropertyPath ? self::tighten($schema, 'minimum', self::number($constraint->min)) : $schema;
                    $schema = null === $constraint->maxPropertyPath ? self::tighten($schema, 'maximum', self::number($constraint->max)) : $schema;
                    break;
                case $constraint instanceof Assert\AbstractComparison && self::isNumeric($schema) && null === $constraint->propertyPath:
                    $schema = self::comparison($schema, $constraint);
                    break;
                case $constraint instanceof Assert\Choice && null !== $constraint->choices && $constraint->strict:
                    $schema = self::choice($schema, $constraint);
                    break;
                case $constraint instanceof Assert\Unique && self::is($schema, 'array'):
                    $schema['uniqueItems'] = true;
                    break;
                case $constraint instanceof Assert\Regex && self::is($schema, 'string') && null !== $pattern = $constraint->getHtmlPattern():
                    // HTML patterns are anchored, JSON Schema patterns are not
                    $schema['pattern'] = '^(?:'.$pattern.')$';
                    break;
                case $constraint instanceof Assert\All && self::is($schema, 'array') && \is_array($schema['items'] ?? null):
                    /** @var array<string, mixed> $items */
                    $items = $schema['items'];
                    $nested = \is_array($constraint->constraints) ? $constraint->constraints : [$constraint->constraints];
                    $schema['items'] = $this->apply($items, array_values(array_filter($nested, static fn (mixed $nested): bool => $nested instanceof Constraint)))[0];
                    break;
                case self::is($schema, 'string') && null !== $format = self::format($constraint):
                    $schema['format'] = $format;
                    break;
                case $constraint instanceof Assert\Ip && self::is($schema, 'string'):
                    $schema += match ($constraint->version[0]) {
                        '4' => ['format' => 'ipv4'],
                        '6' => ['format' => 'ipv6'],
                        default => ['anyOf' => [['format' => 'ipv4'], ['format' => 'ipv6']]],
                    };
                    break;
            }
        }

        return [$schema, $required, $notNull];
    }

    /**
     * @param array<string, mixed> $schema
     *
     * @return array<string, mixed>
     */
    private static function comparison(array $schema, Assert\AbstractComparison $constraint): array
    {
        if (null === $value = self::number($constraint->value)) {
            return $schema;
        }

        return match (true) {
            $constraint instanceof Assert\GreaterThan => self::tighten($schema, 'exclusiveMinimum', $value),
            $constraint instanceof Assert\GreaterThanOrEqual => self::tighten($schema, 'minimum', $value),
            $constraint instanceof Assert\LessThan => self::tighten($schema, 'exclusiveMaximum', $value),
            $constraint instanceof Assert\LessThanOrEqual => self::tighten($schema, 'maximum', $value),
            $constraint instanceof Assert\DivisibleBy && $value > 0 => [...$schema, 'multipleOf' => $value],
            default => $schema,
        };
    }

    /**
     * @param array<string, mixed> $schema
     *
     * @return array<string, mixed>
     */
    private static function choice(array $schema, Assert\Choice $constraint): array
    {
        $choices = array_values($constraint->choices ?? []);

        if (!$constraint->multiple) {
            $schema[$constraint->match ? 'enum' : 'not'] = $constraint->match ? $choices : ['enum' => $choices];

            return $schema;
        }

        if (!self::is($schema, 'array')) {
            return $schema;
        }

        /** @var array<string, mixed> $items */
        $items = \is_array($schema['items'] ?? null) ? $schema['items'] : [];
        $items[$constraint->match ? 'enum' : 'not'] = $constraint->match ? $choices : ['enum' => $choices];
        $schema['items'] = $items;

        return self::tighten(self::tighten($schema, 'minItems', $constraint->min), 'maxItems', $constraint->max);
    }

    private static function format(Constraint $constraint): ?string
    {
        return match (true) {
            $constraint instanceof Assert\Email => 'email',
            $constraint instanceof Assert\Url && !$constraint->relativeProtocol => 'uri',
            $constraint instanceof Assert\Uuid && $constraint->strict => 'uuid',
            $constraint instanceof Assert\Hostname => 'hostname',
            $constraint instanceof Assert\Date => 'date',
            // Other formats, such as the default "Y-m-d H:i:s", are not RFC 3339 date-times
            $constraint instanceof Assert\DateTime && \DateTimeInterface::RFC3339 === $constraint->format => 'date-time',
            default => null,
        };
    }

    /**
     * Sets a bound, keeping the strictest one when the keyword is already set.
     *
     * @param array<string, mixed> $schema
     *
     * @return array<string, mixed>
     */
    private static function tighten(array $schema, string $keyword, int|float|null $value): array
    {
        if (null === $value) {
            return $schema;
        }

        $current = $schema[$keyword] ?? null;
        if (\is_int($current) || \is_float($current)) {
            $value = str_starts_with($keyword, 'min') || 'exclusiveMinimum' === $keyword ? max($current, $value) : min($current, $value);
        }
        $schema[$keyword] = $value;

        return $schema;
    }

    private static function number(mixed $value): int|float|null
    {
        return \is_int($value) || \is_float($value) ? $value : null;
    }

    /**
     * @param array<string, mixed> $schema
     */
    private static function is(array $schema, string $type): bool
    {
        return $type === ($schema['type'] ?? null);
    }

    /**
     * @param array<string, mixed> $schema
     */
    private static function isNumeric(array $schema): bool
    {
        return self::is($schema, 'integer') || self::is($schema, 'number');
    }
}
