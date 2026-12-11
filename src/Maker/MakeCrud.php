<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Maker;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Doctrine\ORM\Mapping\ClassMetadata as ORMClassMetadata;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\Persistence\Mapping\ClassMetadata;
use Ostrel\Attribute\ApiVersion;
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
 * Generates every class needed to expose a Doctrine entity (ADR 0017).
 *
 * @internal
 */
final class MakeCrud extends AbstractMaker
{
    private const array STYLES = ['controller', 'dto'];

    private const array PAGINATIONS = ['page', 'cursor'];

    public function __construct(
        private readonly FieldProvider $fieldProvider,
        private readonly DtoGenerator $dtoGenerator,
        private readonly CrudGenerator $crudGenerator,
        private readonly ?ManagerRegistry $registry,
    ) {
    }

    public static function getCommandName(): string
    {
        return 'ostrel:make:crud';
    }

    public static function getCommandDescription(): string
    {
        return 'Create the API of a Doctrine entity';
    }

    public function configureCommand(Command $command, InputConfiguration $inputConfig): void
    {
        $command
            ->addArgument('entity', InputArgument::OPTIONAL, 'Entity to expose (e.g. <fg=yellow>Book</>)')
            ->addOption('style', null, InputOption::VALUE_REQUIRED, 'Where the routes are declared: controller, dto', suggestedValues: self::STYLES)
            ->addOption('path', null, InputOption::VALUE_REQUIRED, 'Path of the collection')
            ->addOption('pagination', null, InputOption::VALUE_REQUIRED, 'Pagination of the list: page, cursor', 'page', self::PAGINATIONS)
            ->addOption('api-version', null, InputOption::VALUE_REQUIRED, 'API version of the routes (e.g. <fg=yellow>2</>), see #[ApiVersion]')
            ->setHelp(<<<'HELP'
                The <info>%command.name%</info> command creates the API of a Doctrine entity: list, read, create, replace, partial update and delete.

                  <info>php %command.full_name% Book --path=/books</info>

                By default, the routes are the methods of a controller. Use <comment>--style=dto</comment> to declare them on the DTOs, with a handler per route:

                  <info>php %command.full_name% Book --style=dto</info>

                The list is paginated by page number. Use <comment>--pagination=cursor</comment> to paginate it by cursor; nullable fields are then not sortable:

                  <info>php %command.full_name% Book --pagination=cursor</info>

                Use <comment>--api-version</comment> to serve the routes in a version of the API, under its prefix:

                  <info>php %command.full_name% Book --api-version=2</info>
                HELP);
    }

    public function configureDependencies(DependencyBuilder $dependencies): void
    {
        $dependencies->addClassDependency(DoctrineBundle::class, 'orm');
    }

    public function generate(InputInterface $input, ConsoleStyle $io, Generator $generator): void
    {
        $name = $input->getArgument('entity');
        if (!\is_string($name) || '' === trim($name)) {
            throw new InvalidArgumentException('The name of the entity is missing.');
        }
        $entity = (new \ReflectionClass(FieldProvider::resolve(trim($name), $generator)))->name;
        $metadata = $this->registry?->getManagerForClass($entity)?->getClassMetadata($entity) ?? throw new InvalidArgumentException(\sprintf('The class "%s" is not a Doctrine entity.', $entity));

        $style = $input->getOption('style');
        $style ??= $input->isInteractive() ? $io->choice('Where are the routes declared?', self::STYLES, 'controller') : 'controller';
        if (!\in_array($style, self::STYLES, true)) {
            throw new InvalidArgumentException(\sprintf('The style must be one of: %s.', implode(', ', self::STYLES)));
        }

        $pagination = $input->getOption('pagination');
        if (!\in_array($pagination, self::PAGINATIONS, true)) {
            throw new InvalidArgumentException(\sprintf('The pagination must be one of: %s.', implode(', ', self::PAGINATIONS)));
        }

        $apiVersion = $input->getOption('api-version');
        if (null !== $apiVersion) {
            try {
                new ApiVersion(\is_string($apiVersion) ? $apiVersion : '');
            } catch (\InvalidArgumentException $exception) {
                throw new InvalidArgumentException($exception->getMessage(), previous: $exception);
            }
        }

        $prefix = $generator->getRootNamespace().'\Entity\\';
        $relativeName = str_starts_with($entity, $prefix) ? substr($entity, \strlen($prefix)) : Str::getShortClassName($entity);

        $path = $input->getOption('path');
        $path ??= $input->isInteractive() ? $io->ask('Path of the collection', RoutePath::of($relativeName)) : RoutePath::of($relativeName);
        if (!\is_string($path) || !str_starts_with($path, '/') || str_ends_with($path, '/')) {
            throw new InvalidArgumentException('The path of the collection must start with "/", and not end with it.');
        }

        [$createFields, $skipped] = $this->fieldProvider->read($entity, DtoType::Input);
        [$updateFields, $notUpdated] = $this->fieldProvider->read($entity, DtoType::Partial);
        [$viewFields, $notShown] = $this->fieldProvider->read($entity, DtoType::Output);
        [$filterFields] = $this->fieldProvider->read($entity, DtoType::Filter);
        // JSON columns cannot be compared
        $filterFields = array_values(array_filter($filterFields, static fn (Field $field): bool => 'array' !== $field->type && $metadata->hasField($field->name)));
        if ([] === $createFields || [] === $updateFields || [] === $viewFields || [] === $filterFields) {
            throw new InvalidArgumentException(\sprintf('The entity "%s" needs properties that can be read and written, with a supported type.', $entity));
        }

        $resource = self::resource($entity, $path, $metadata, $filterFields, $generator->getRootNamespace(), $relativeName, 'cursor' === $pagination, \is_string($apiVersion) ? $apiVersion : null);
        $handlers = [];
        if ('dto' === $style) {
            $shortName = Str::getShortClassName($entity);
            foreach (CrudOperation::cases() as $operation) {
                if ($operation->hasDto()) {
                    $handlers[$operation->value] = \sprintf('%s\Handler\%s\%s%sHandler', $generator->getRootNamespace(), $relativeName, ucfirst($operation->value), $shortName);
                    $this->crudGenerator->handler($generator, $handlers[$operation->value], $resource, $operation);
                }
            }
        }

        foreach ([
            [CrudOperation::List, DtoType::Filter, $filterFields, GetList::class, $path, $resource->listArguments()],
            [CrudOperation::Create, DtoType::Input, $createFields, Post::class, $path, 'status: 201'],
            // Same properties as the partial update: those that can be changed on an existing entity
            [CrudOperation::Replace, DtoType::Input, $updateFields, Put::class, $path.$resource->itemPath(), ''],
            [CrudOperation::Update, DtoType::Partial, $updateFields, Patch::class, $path.$resource->itemPath(), ''],
        ] as [$operation, $type, $fields, $attribute, $routePath, $arguments]) {
            $route = isset($handlers[$operation->value]) ? new DtoRoute($attribute, $routePath, $handlers[$operation->value], $arguments, $resource->apiVersion) : null;
            $this->dtoGenerator->generate($generator, $resource->dtos[$operation->value], $type, $fields, $route);
        }
        $this->dtoGenerator->generate($generator, $resource->view, DtoType::Output, $viewFields);

        $this->crudGenerator->controller(
            $generator,
            \sprintf('%s\Controller\%sController', $generator->getRootNamespace(), $relativeName),
            $resource,
            'dto' === $style ? [CrudOperation::Show, CrudOperation::Delete] : CrudOperation::cases(),
        );
        $generator->writeChanges();

        $this->writeSuccessMessage($io);
        FieldProvider::report($io, $entity, $notUpdated + $notShown + $skipped);
        if ([] !== $missing = self::missingArguments($entity, $createFields)) {
            $io->warning(\sprintf('The constructor of "%s" requires "%s", which the input DTO does not hold: complete the creation.', $entity, implode('", "', $missing)));
        }
        $io->text('Next: remove the properties that clients must not read or write from the DTOs, and protect the routes.');
    }

    /**
     * @param class-string          $entity
     * @param ClassMetadata<object> $metadata
     * @param non-empty-list<Field> $filterFields
     * @param bool                  $cursor       Whether the list is paginated by cursor: rows with NULL in a sorted column would be skipped (ADR 0022)
     * @param string|null           $apiVersion   API version of the routes (ADR 0023)
     */
    private static function resource(string $entity, string $path, ClassMetadata $metadata, array $filterFields, string $rootNamespace, string $relativeName, bool $cursor, ?string $apiVersion): CrudResource
    {
        $identifiers = $metadata->getIdentifierFieldNames();
        $identifier = $identifiers[0] ?? null;
        if (1 !== \count($identifiers) || null === $identifier || !$metadata->hasField($identifier)) {
            throw new InvalidArgumentException(\sprintf('The entity "%s" must have a single identifier, which is not an association.', $entity));
        }

        $shortName = Str::getShortClassName($entity);
        $dto = \sprintf('%s\Dto\%s\\', $rootNamespace, $relativeName);

        return new CrudResource(
            $entity,
            $path,
            $identifier,
            \in_array($metadata->getTypeOfField($identifier), ['integer', 'smallint', 'bigint'], true) ? '<\d+>' : '',
            array_values(array_unique([$identifier, ...array_map(
                static fn (Field $field): string => $field->name,
                $cursor ? array_filter($filterFields, static fn (Field $field): bool => !$metadata instanceof ORMClassMetadata || !$metadata->isNullable($field->name)) : $filterFields,
            )])),
            [
                CrudOperation::List->value => \sprintf('%s\Filter\%sFilter', $rootNamespace, $relativeName),
                CrudOperation::Create->value => $dto.'Create'.$shortName,
                CrudOperation::Replace->value => $dto.'Replace'.$shortName,
                CrudOperation::Update->value => $dto.'Update'.$shortName,
            ],
            $dto.$shortName.'View',
            $cursor,
            $apiVersion,
        );
    }

    /**
     * The constructor arguments that the creation cannot give.
     *
     * @param class-string $entity
     * @param list<Field>  $fields
     *
     * @return list<string>
     */
    private static function missingArguments(string $entity, array $fields): array
    {
        $names = array_map(static fn (Field $field): string => $field->name, $fields);
        $missing = [];
        foreach ((new \ReflectionClass($entity))->getConstructor()?->getParameters() ?? [] as $parameter) {
            if (!$parameter->isOptional() && !$parameter->allowsNull() && !\in_array($parameter->name, $names, true)) {
                $missing[] = $parameter->name;
            }
        }

        return $missing;
    }
}
