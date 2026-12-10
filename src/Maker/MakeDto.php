<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Maker;

use Symfony\Bundle\MakerBundle\ConsoleStyle;
use Symfony\Bundle\MakerBundle\DependencyBuilder;
use Symfony\Bundle\MakerBundle\Generator;
use Symfony\Bundle\MakerBundle\InputConfiguration;
use Symfony\Bundle\MakerBundle\Maker\AbstractMaker;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;

/**
 * Generates an input or output DTO (ADR 0017).
 *
 * @internal
 */
final class MakeDto extends AbstractMaker
{
    private const array TYPES = [DtoType::Input->value, DtoType::Partial->value, DtoType::Output->value];

    public function __construct(
        private readonly FieldProvider $fieldProvider,
        private readonly DtoGenerator $dtoGenerator,
    ) {
    }

    public static function getCommandName(): string
    {
        return 'ostrel:make:dto';
    }

    public static function getCommandDescription(): string
    {
        return 'Create an input or output DTO';
    }

    public function configureCommand(Command $command, InputConfiguration $inputConfig): void
    {
        $command
            ->addArgument('name', InputArgument::OPTIONAL, 'Name of the DTO (e.g. <fg=yellow>Book\CreateBook</>)')
            ->addOption('type', null, InputOption::VALUE_REQUIRED, \sprintf('Type of the DTO: %s', implode(', ', self::TYPES)), suggestedValues: self::TYPES)
            ->addOption('from', null, InputOption::VALUE_REQUIRED, 'Class whose properties are copied, such as an entity')
            ->setHelp(<<<'HELP'
                The <info>%command.name%</info> command creates a DTO in <comment>src/Dto/</comment>, and asks for its properties:

                  <info>php %command.full_name% 'Book\CreateBook'</info>

                Use <comment>--from</comment> to copy the properties of a class, or of an entity given by its short name:

                  <info>php %command.full_name% 'Book\BookView' --type=output --from=Book</info>

                The types are <comment>input</comment> (the default), <comment>output</comment>, and <comment>partial</comment> for the payload of a PATCH request.
                HELP);
    }

    public function configureDependencies(DependencyBuilder $dependencies): void
    {
    }

    public function interact(InputInterface $input, ConsoleStyle $io, Command $command): void
    {
        if (null === $input->getOption('type')) {
            $input->setOption('type', $io->choice('Type of the DTO', self::TYPES, DtoType::Input->value));
        }
    }

    public function generate(InputInterface $input, ConsoleStyle $io, Generator $generator): void
    {
        $name = $input->getArgument('name');
        if (!\is_string($name) || '' === trim($name)) {
            throw new InvalidArgumentException('The name of the DTO is missing.');
        }

        $type = $input->getOption('type') ?? DtoType::Input->value;
        if (!\in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException(\sprintf('The type of the DTO must be one of: %s.', implode(', ', self::TYPES)));
        }

        $type = DtoType::from($type);
        $class = $generator->createClassNameDetails($name, 'Dto\\')->getFullName();
        $this->dtoGenerator->generate($generator, $class, $type, $this->fieldProvider->fields($input, $io, $generator, $type));
        $generator->writeChanges();

        $this->writeSuccessMessage($io);
        $io->text(DtoType::Output === $type
            ? 'Next: return the DTO from a controller.'
            : 'Next: review the constraints, and map the DTO in a controller with #[MapRequestPayload].');
    }
}
