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
 * Generates a controller with an Ostrel route (ADR 0017).
 *
 * @internal
 */
final class MakeController extends AbstractMaker
{
    private const string TEMPLATE = __DIR__.'/../../templates/maker/Controller.tpl.php';

    public static function getCommandName(): string
    {
        return 'ostrel:make:controller';
    }

    public static function getCommandDescription(): string
    {
        return 'Create a controller with an Ostrel route';
    }

    public function configureCommand(Command $command, InputConfiguration $inputConfig): void
    {
        $command
            ->addArgument('name', InputArgument::OPTIONAL, 'Name of the controller (e.g. <fg=yellow>Book</>)')
            ->addOption('invokable', null, InputOption::VALUE_NONE, 'Create a controller with a single "__invoke()" method')
            ->setHelp(<<<'HELP'
                The <info>%command.name%</info> command creates a controller in <comment>src/Controller/</comment>:

                  <info>php %command.full_name% Book</info>

                Use a namespace to create it in a subdirectory, and <comment>--invokable</comment> for a single action:

                  <info>php %command.full_name% 'Admin\ShowBook' --invokable</info>
                HELP);
    }

    public function configureDependencies(DependencyBuilder $dependencies): void
    {
    }

    public function generate(InputInterface $input, ConsoleStyle $io, Generator $generator): void
    {
        $name = $input->getArgument('name');
        if (!\is_string($name) || '' === trim($name)) {
            throw new InvalidArgumentException('The name of the controller is missing.');
        }

        $class = $generator->createClassNameDetails($name, 'Controller\\', 'Controller');

        $generator->generateClass($class->getFullName(), self::TEMPLATE, [
            'path' => RoutePath::of($class->getRelativeNameWithoutSuffix()),
            'invokable' => true === $input->getOption('invokable'),
        ]);
        $generator->writeChanges();

        $this->writeSuccessMessage($io);
        $io->text('Next: open the controller, and return an output DTO instead of the sample array.');
    }
}
