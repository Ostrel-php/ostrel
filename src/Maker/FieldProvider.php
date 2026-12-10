<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Maker;

use Symfony\Bundle\MakerBundle\ConsoleStyle;
use Symfony\Bundle\MakerBundle\Generator;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Input\InputInterface;

/**
 * Gets the fields of a DTO from the "--from" option, or by asking for them.
 *
 * @internal
 */
final readonly class FieldProvider
{
    private const array TYPES = ['string', 'int', 'float', 'bool', 'array', 'datetime'];

    /**
     * @param list<string> $reserved Query parameters reserved by pagination and sorting (ADR 0013)
     */
    public function __construct(
        private ClassFields $classFields,
        private array $reserved,
    ) {
    }

    /**
     * @return non-empty-list<Field>
     */
    public function fields(InputInterface $input, ConsoleStyle $io, Generator $generator, DtoType $type): array
    {
        $from = $input->getOption('from');
        $fields = match (true) {
            \is_string($from) => $this->readAndReport(self::resolve($from, $generator), $io, $type),
            $input->isInteractive() => $this->ask($io, $type),
            default => throw new InvalidArgumentException('The fields are missing: use the "--from" option, or run the command interactively.'),
        };

        return [] !== $fields ? $fields : throw new InvalidArgumentException('The class would have no property.');
    }

    /**
     * @param class-string $class
     *
     * @return array{list<Field>, array<string, string>} The fields, and the reasons why other properties are skipped
     */
    public function read(string $class, DtoType $type): array
    {
        [$fields, $skipped] = $this->classFields->read($class, $type);

        if (DtoType::Filter === $type) {
            foreach ($fields as $field) {
                if (\in_array($field->name, $this->reserved, true)) {
                    $skipped[$field->name] = 'reserved for pagination and sorting';
                }
            }
            $fields = array_values(array_filter($fields, static fn (Field $field): bool => !isset($skipped[$field->name])));
        }

        return [$fields, $skipped];
    }

    /**
     * @param array<string, string> $skipped
     */
    public static function report(ConsoleStyle $io, string $class, array $skipped): void
    {
        if ([] !== $skipped) {
            $io->text(\sprintf('Skipped properties of <comment>%s</comment>:', $class));
            $io->listing(array_map(static fn (string $name, string $reason): string => \sprintf('%s: %s', $name, $reason), array_keys($skipped), $skipped));
        }
    }

    /**
     * @param class-string $class
     *
     * @return list<Field>
     */
    private function readAndReport(string $class, ConsoleStyle $io, DtoType $type): array
    {
        [$fields, $skipped] = $this->read($class, $type);
        self::report($io, $class, $skipped);

        return $fields;
    }

    /**
     * @return list<Field>
     */
    private function ask(ConsoleStyle $io, DtoType $type): array
    {
        $fields = [];
        while (true) {
            $name = $io->ask([] === $fields ? 'Name of the first property' : 'Name of the next property (press <return> to stop)', null, function (mixed $name) use ($fields, $type): ?string {
                return !\is_string($name) || '' === $name ? null : $this->validateName($name, array_keys($fields), $type);
            });
            if (!\is_string($name)) {
                return array_values($fields);
            }

            $fieldType = $io->ask(\sprintf('Type (%s, or the class of an enum, a date or a UID)', implode(', ', self::TYPES)), 'string', self::validateType(...));
            \assert(\is_string($fieldType));
            // Every property of a filter is optional
            $nullable = DtoType::Filter !== $type && $io->confirm('Can it be null?', false);
            $fields[$name] = new Field($name, $fieldType, $nullable, itemType: 'array' === $fieldType ? 'array<mixed>' : null);
        }
    }

    /**
     * @param list<string> $existing
     */
    private function validateName(string $name, array $existing, DtoType $type): string
    {
        return match (true) {
            1 !== preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D', $name) || 'this' === $name => throw new InvalidArgumentException(\sprintf('"%s" is not a valid property name.', $name)),
            \in_array($name, $existing, true) => throw new InvalidArgumentException(\sprintf('The property "%s" already exists.', $name)),
            DtoType::Filter === $type && \in_array($name, $this->reserved, true) => throw new InvalidArgumentException(\sprintf('"%s" is reserved for pagination and sorting.', $name)),
            default => $name,
        };
    }

    private static function validateType(mixed $type): string
    {
        $type = 'datetime' === $type ? \DateTimeImmutable::class : ltrim(\is_string($type) ? $type : '', '\\');

        return Field::supports($type) ? $type : throw new InvalidArgumentException(\sprintf('The type "%s" does not exist or is not supported.', $type));
    }

    /**
     * Accepts the short name of an entity.
     *
     * @return class-string
     */
    public static function resolve(string $class, Generator $generator): string
    {
        foreach ([ltrim($class, '\\'), $generator->getRootNamespace().'\Entity\\'.$class] as $candidate) {
            if (class_exists($candidate)) {
                return $candidate;
            }
        }

        throw new InvalidArgumentException(\sprintf('The class "%s" does not exist.', $class));
    }
}
