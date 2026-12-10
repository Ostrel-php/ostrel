<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Maker;

use Symfony\Bundle\MakerBundle\Generator;

/**
 * Writes the code of DTOs.
 *
 * @internal
 */
final readonly class DtoGenerator
{
    private const string TEMPLATE = __DIR__.'/../../templates/maker/Dto.tpl.php';

    /**
     * @param string                $class  Full name of the class to create
     * @param non-empty-list<Field> $fields
     * @param DtoRoute|null         $route  Route to declare on the DTO
     */
    public function generate(Generator $generator, string $class, DtoType $type, array $fields, ?DtoRoute $route = null): void
    {
        $imports = new Imports($class);
        if (array_any($fields, static fn (Field $field): bool => [] !== self::constraints($field, $type))) {
            $imports->addNamespace('Symfony\Component\Validator\Constraints', 'Assert');
        }

        $attribute = $route?->code($imports);
        $properties = [];
        foreach ($fields as $field) {
            $constraints = self::constraints($field, $type);
            $nullable = $field->nullable || DtoType::Filter === $type;

            $properties[] = [
                'name' => $field->name,
                'type' => ($nullable ? '?' : '').(class_exists($field->type) || interface_exists($field->type) ? $imports->add($field->type) : $field->type),
                'doc' => null !== $field->itemType ? $field->itemType.($nullable ? '|null' : '') : null,
                'constraints' => $constraints,
                'optional' => $nullable && \in_array($type, [DtoType::Input, DtoType::Filter], true),
            ];
        }

        // Required constructor parameters come first
        usort($properties, static fn (array $a, array $b): int => $a['optional'] <=> $b['optional']);

        $generator->generateClass($class, self::TEMPLATE, [
            'uses' => $imports->statements(),
            'attribute' => $attribute,
            'properties' => $properties,
            'partial' => DtoType::Partial === $type,
        ]);
    }

    /**
     * The constraints implied by the type of an input field.
     *
     * @return list<string>
     */
    private static function constraints(Field $field, DtoType $type): array
    {
        if ('string' !== $field->type || !\in_array($type, [DtoType::Input, DtoType::Partial], true)) {
            return [];
        }

        $constraints = [];
        if (!$field->nullable) {
            // An absent field is validated as null (ADR 0018)
            $constraints[] = DtoType::Partial === $type ? 'NotBlank(allowNull: true)' : 'NotBlank';
        }
        if (null !== $field->length) {
            $constraints[] = \sprintf('Length(max: %d)', $field->length);
        }

        return $constraints;
    }
}
