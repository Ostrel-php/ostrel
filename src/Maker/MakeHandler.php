<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Maker;

use Ostrel\Attribute\GetList;
use Ostrel\Attribute\Patch;
use Ostrel\Attribute\Post;
use Ostrel\Attribute\Put;
use Symfony\Bundle\MakerBundle\ConsoleStyle;
use Symfony\Bundle\MakerBundle\DependencyBuilder;
use Symfony\Bundle\MakerBundle\Generator;
use Symfony\Bundle\MakerBundle\InputConfiguration;
use Symfony\Bundle\MakerBundle\Maker\AbstractMaker;
use Symfony\Bundle\MakerBundle\Str;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;

/**
 * Generates a handler, and declares its route on the input DTO (ADR 0008, ADR 0017).
 *
 * @internal
 */
final class MakeHandler extends AbstractMaker
{
    private const string TEMPLATE = __DIR__.'/../../templates/maker/Handler.tpl.php';

    private const array METHODS = ['post' => Post::class, 'put' => Put::class, 'patch' => Patch::class, 'get-list' => GetList::class];

    public static function getCommandName(): string
    {
        return 'ostrel:make:handler';
    }

    public static function getCommandDescription(): string
    {
        return 'Create a handler, and declare its route on an input DTO';
    }

    public function configureCommand(Command $command, InputConfiguration $inputConfig): void
    {
        $command
            ->addArgument('dto', InputArgument::OPTIONAL, 'Existing input DTO or filter (e.g. <fg=yellow>Book\CreateBook</>)')
            ->addOption('method', null, InputOption::VALUE_REQUIRED, \sprintf('Route to declare: %s', implode(', ', array_keys(self::METHODS))), suggestedValues: array_keys(self::METHODS))
            ->addOption('path', null, InputOption::VALUE_REQUIRED, 'Path of the route')
            ->addOption('name', null, InputOption::VALUE_REQUIRED, 'Name of the handler, guessed from the DTO by default')
            ->setHelp(<<<'HELP'
                The <info>%command.name%</info> command creates a handler in <comment>src/Handler/</comment>, and declares its route on the DTO:

                  <info>php %command.full_name% 'Book\CreateBook'</info>

                The DTO must exist: create it with <comment>ostrel:make:dto</comment> or <comment>ostrel:make:filter</comment>.
                The route is guessed from its name, and can be changed:

                  <info>php %command.full_name% 'Book\CreateBook' --method=post --path=/books</info>
                HELP);
    }

    public function configureDependencies(DependencyBuilder $dependencies): void
    {
    }

    public function generate(InputInterface $input, ConsoleStyle $io, Generator $generator): void
    {
        [$dto, $relativeName, $isFilter] = self::dto($input->getArgument('dto'), $generator);
        $file = self::file($dto, $generator);

        $method = $input->getOption('method') ?? self::guessMethod($dto, $isFilter);
        if (null === $input->getOption('method') && $input->isInteractive()) {
            $method = $io->choice('Route to declare', array_keys(self::METHODS), $method);
        }
        if (!\is_string($method) || !isset(self::METHODS[$method])) {
            throw new InvalidArgumentException(\sprintf('The method must be one of: %s.', implode(', ', array_keys(self::METHODS))));
        }

        $path = $input->getOption('path') ?? self::guessPath($relativeName, $method);
        if (null === $input->getOption('path') && $input->isInteractive()) {
            $path = $io->ask('Path of the route', \is_string($path) ? $path : null);
        }
        if (!\is_string($path) || !str_starts_with($path, '/')) {
            throw new InvalidArgumentException('The path of the route must start with "/".');
        }

        $name = $input->getOption('name');
        $handler = $generator->createClassNameDetails(\is_string($name) && '' !== $name ? $name : self::guessHandler($relativeName, $isFilter), 'Handler\\', 'Handler')->getFullName();

        $isList = 'get-list' === $method;
        $uses = $isList
            ? ['Ostrel\Attribute\MapFilter', 'Ostrel\Pagination\Page', 'Ostrel\Pagination\Pagination']
            : ['Symfony\Component\HttpKernel\Attribute\MapRequestPayload'];
        if (Str::getNamespace($dto) !== Str::getNamespace($handler)) {
            $uses[] = $dto;
        }
        sort($uses);

        $generator->generateClass($handler, self::TEMPLATE, [
            'uses' => $uses,
            'dto' => Str::getShortClassName($dto),
            'variables' => self::variables($path),
            'list' => $isList,
        ]);

        $editor = new ClassEditor((string) file_get_contents($file));
        $editor->addAttribute(\sprintf(
            '#[%s(%s, handler: %s::class%s)]',
            $editor->import(self::METHODS[$method]),
            RoutePath::code($path),
            $editor->import($handler),
            'post' === $method ? ', status: 201' : '',
        ));
        $generator->dumpFile($file, $editor->code());
        $generator->writeChanges();

        $this->writeSuccessMessage($io);
        $io->text('Next: write the handler, and return an output DTO.');
    }

    /**
     * @return array{class-string, string, bool} The DTO, its name in its directory, and whether it is a filter
     */
    private static function dto(mixed $name, Generator $generator): array
    {
        if (!\is_string($name) || '' === trim($name)) {
            throw new InvalidArgumentException('The name of the DTO is missing.');
        }

        $name = ltrim(trim($name), '\\');
        $dtoPrefix = $generator->getRootNamespace().'\Dto\\';
        $filterPrefix = $generator->getRootNamespace().'\Filter\\';
        foreach ([$name, $dtoPrefix.$name, $filterPrefix.$name] as $class) {
            if (!class_exists($class)) {
                continue;
            }

            // The name as declared, whatever the case typed
            $class = (new \ReflectionClass($class))->name;
            $isFilter = str_starts_with($class, $filterPrefix);

            return [$class, match (true) {
                $isFilter => substr($class, \strlen($filterPrefix)),
                str_starts_with($class, $dtoPrefix) => substr($class, \strlen($dtoPrefix)),
                default => Str::getShortClassName($class),
            }, $isFilter];
        }

        throw new InvalidArgumentException(\sprintf('The DTO "%s" does not exist: create it with "ostrel:make:dto" or "ostrel:make:filter".', $name));
    }

    /**
     * @param class-string $dto
     */
    private static function file(string $dto, Generator $generator): string
    {
        $file = (new \ReflectionClass($dto))->getFileName();
        $root = $generator->getRootDirectory().'/';
        if (false === $file || !str_starts_with($file, $root) || str_starts_with($file, $root.'vendor/')) {
            throw new InvalidArgumentException(\sprintf('The class "%s" does not belong to the application: the route cannot be declared on it.', $dto));
        }

        return $file;
    }

    private static function guessMethod(string $dto, bool $isFilter): string
    {
        $shortName = Str::getShortClassName($dto);

        return match (true) {
            $isFilter => 'get-list',
            str_starts_with($shortName, 'Replace') => 'put',
            str_starts_with($shortName, 'Update') => 'patch',
            default => 'post',
        };
    }

    /**
     * "Book\UpdateBook" gives "/book/{id}", "BookFilter" gives "/book".
     */
    private static function guessPath(string $relativeName, string $method): string
    {
        $namespace = Str::getNamespace($relativeName);
        $resource = '' !== $namespace ? $namespace : Str::removeSuffix($relativeName, 'Filter');

        return RoutePath::of($resource).(\in_array($method, ['put', 'patch'], true) ? '/{id}' : '');
    }

    /**
     * "Book\CreateBook" is kept, "BookFilter" gives "Book\ListBook".
     */
    private static function guessHandler(string $relativeName, bool $isFilter): string
    {
        if (!$isFilter) {
            return $relativeName;
        }

        $resource = Str::removeSuffix($relativeName, 'Filter');

        return $resource.'\List'.Str::getShortClassName($resource);
    }

    /**
     * @return list<string> The variables of a path
     */
    private static function variables(string $path): array
    {
        preg_match_all('/\{!?([a-zA-Z_]\w*)/', $path, $matches);

        return $matches[1];
    }
}
