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
 * Generates a filter DTO (ADR 0013, ADR 0017).
 *
 * @internal
 */
final class MakeFilter extends AbstractMaker
{
    public function __construct(
        private readonly FieldProvider $fieldProvider,
        private readonly DtoGenerator $dtoGenerator,
    ) {
    }

    public static function getCommandName(): string
    {
        return 'ostrel:make:filter';
    }

    public static function getCommandDescription(): string
    {
        return 'Create the filter DTO of a collection';
    }

    public function configureCommand(Command $command, InputConfiguration $inputConfig): void
    {
        $command
            ->addArgument('name', InputArgument::OPTIONAL, 'Name of the filter (e.g. <fg=yellow>Book</>)')
            ->addOption('from', null, InputOption::VALUE_REQUIRED, 'Class whose properties are copied, such as an entity')
            ->setHelp(<<<'HELP'
                The <info>%command.name%</info> command creates a filter in <comment>src/Filter/</comment>, and asks for its properties:

                  <info>php %command.full_name% Book</info>

                Use <comment>--from</comment> to copy the properties of a class, or of an entity given by its short name:

                  <info>php %command.full_name% Book --from=Book</info>

                Every property of a filter is optional.
                HELP);
    }

    public function configureDependencies(DependencyBuilder $dependencies): void
    {
    }

    public function generate(InputInterface $input, ConsoleStyle $io, Generator $generator): void
    {
        $name = $input->getArgument('name');
        if (!\is_string($name) || '' === trim($name)) {
            throw new InvalidArgumentException('The name of the filter is missing.');
        }

        $class = $generator->createClassNameDetails($name, 'Filter\\', 'Filter')->getFullName();
        $this->dtoGenerator->generate($generator, $class, DtoType::Filter, $this->fieldProvider->fields($input, $io, $generator, DtoType::Filter));
        $generator->writeChanges();

        $this->writeSuccessMessage($io);
        $io->text('Next: map the filter in a #[GetList] controller with #[MapFilter].');
    }
}
