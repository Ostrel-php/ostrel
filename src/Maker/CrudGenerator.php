<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Maker;

use Doctrine\ORM\EntityManagerInterface;
use Ostrel\Attribute\Delete;
use Ostrel\Attribute\Get;
use Ostrel\Attribute\GetList;
use Ostrel\Attribute\MapFilter;
use Ostrel\Attribute\Patch;
use Ostrel\Attribute\Post;
use Ostrel\Attribute\Put;
use Ostrel\Bridge\Doctrine\QueryFilter;
use Ostrel\Bridge\Doctrine\QueryPaginator;
use Ostrel\Pagination\CursorPage;
use Ostrel\Pagination\CursorPagination;
use Ostrel\Pagination\Page;
use Ostrel\Pagination\Pagination;
use Ostrel\Sorting\Sort;
use Symfony\Bundle\MakerBundle\Generator;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\ObjectMapper\ObjectMapperInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Writes the operations of a CRUD, as the methods of a controller or as handlers.
 *
 * @internal
 */
final readonly class CrudGenerator
{
    private const string TEMPLATE = __DIR__.'/../../templates/maker/Crud.tpl.php';

    /**
     * @param string                        $class      Full name of the controller
     * @param non-empty-list<CrudOperation> $operations
     */
    public function controller(Generator $generator, string $class, CrudResource $resource, array $operations): void
    {
        $imports = new Imports($class);
        $attribute = \sprintf('#[%s(%s)]', $imports->add(Route::class), RoutePath::code($resource->path));
        if (null !== $version = $resource->apiVersionAttribute($imports)) {
            $attribute .= "\n".$version;
        }
        $methods = [];
        foreach ($operations as $operation) {
            $methods[] = ['name' => $operation->value, 'attribute' => self::attribute($operation, $resource, $imports)] + self::method($operation, $resource, $imports);
        }

        self::generate($generator, $class, $imports, $attribute, $methods);
    }

    /**
     * @param string $class Full name of the handler
     */
    public function handler(Generator $generator, string $class, CrudResource $resource, CrudOperation $operation): void
    {
        $imports = new Imports($class);

        self::generate($generator, $class, $imports, null, [['name' => '__invoke', 'attribute' => null] + self::method($operation, $resource, $imports)]);
    }

    /**
     * @param list<array{name: string, attribute: string|null, doc: string|null, parameters: string, return: string, body: string}> $methods
     */
    private static function generate(Generator $generator, string $class, Imports $imports, ?string $attribute, array $methods): void
    {
        // Only the services used
        $code = implode('', array_column($methods, 'body'));
        $services = [];
        foreach ([
            'entityManager' => EntityManagerInterface::class,
            'objectMapper' => ObjectMapperInterface::class,
            'queryFilter' => QueryFilter::class,
            'queryPaginator' => QueryPaginator::class,
        ] as $name => $service) {
            if (str_contains($code, '$this->'.$name.'->')) {
                $services[$name] = $imports->add($service);
            }
        }

        $generator->generateClass($class, self::TEMPLATE, [
            'uses' => $imports->statements(),
            'attribute' => $attribute,
            'services' => $services,
            'methods' => $methods,
        ]);
    }

    private static function attribute(CrudOperation $operation, CrudResource $resource, Imports $imports): string
    {
        $item = RoutePath::code($resource->itemPath());
        [$class, $arguments] = match ($operation) {
            CrudOperation::List => [GetList::class, "'', ".$resource->listArguments()],
            CrudOperation::Show => [Get::class, $item],
            CrudOperation::Create => [Post::class, "'', status: 201"],
            CrudOperation::Replace => [Put::class, $item],
            CrudOperation::Update => [Patch::class, $item],
            CrudOperation::Delete => [Delete::class, $item],
        };

        return \sprintf('#[%s(%s)]', $imports->add($class), $arguments);
    }

    /**
     * @return array{doc: string|null, parameters: string, return: string, body: string}
     */
    private static function method(CrudOperation $operation, CrudResource $resource, Imports $imports): array
    {
        if (CrudOperation::List === $operation) {
            return self::list($resource, $imports);
        }

        // The classes of Ostrel first: an entity may be named "Post"
        $payload = $operation->hasDto() ? \sprintf('#[%s] %s $input', $imports->add(MapRequestPayload::class), $imports->add($resource->dtos[$operation->value])) : '';
        $view = CrudOperation::Delete !== $operation ? $imports->add($resource->view) : '';
        $entity = self::entity($resource, $imports);
        $variable = '$'.$resource->variable();
        $return = \sprintf('return $this->objectMapper->map(%s, %s::class);', $variable, $view);

        return match ($operation) {
            CrudOperation::Show => [
                'doc' => null,
                'parameters' => $entity.' '.$variable,
                'return' => $view,
                'body' => $return,
            ],
            CrudOperation::Create => [
                'doc' => null,
                'parameters' => $payload,
                'return' => $view,
                'body' => <<<PHP
                    {$variable} = \$this->objectMapper->map(\$input, {$entity}::class);
                    \$this->entityManager->persist({$variable});
                    \$this->entityManager->flush();

                    {$return}
                    PHP,
            ],
            CrudOperation::Replace, CrudOperation::Update => [
                'doc' => null,
                'parameters' => \sprintf('%s %s, %s', $entity, $variable, $payload),
                'return' => $view,
                'body' => <<<PHP
                    \$this->objectMapper->map(\$input, {$variable});
                    \$this->entityManager->flush();

                    {$return}
                    PHP,
            ],
            CrudOperation::Delete => [
                'doc' => null,
                'parameters' => $entity.' '.$variable,
                'return' => 'void',
                'body' => <<<PHP
                    \$this->entityManager->remove({$variable});
                    \$this->entityManager->flush();
                    PHP,
            ],
        };
    }

    /**
     * @return array{doc: string, parameters: string, return: string, body: string}
     */
    private static function list(CrudResource $resource, Imports $imports): array
    {
        $page = $imports->add($resource->cursor ? CursorPage::class : Page::class);
        $parameters = \sprintf('%s $pagination, %s $sort, #[%s] ', $imports->add($resource->cursor ? CursorPagination::class : Pagination::class), $imports->add(Sort::class), $imports->add(MapFilter::class));
        $paginate = $resource->cursor ? 'paginateByCursor' : 'paginate';
        $filter = $imports->add($resource->dtos[CrudOperation::List->value]);
        $view = $imports->add($resource->view);
        $entity = self::entity($resource, $imports);

        return [
            'doc' => \sprintf('@return %s<%s>', $page, $view),
            'parameters' => \sprintf('%s%s $filter = new %2$s()', $parameters, $filter),
            'return' => $page,
            'body' => <<<PHP
                \$query = \$this->entityManager->createQueryBuilder()->select('e')->from({$entity}::class, 'e');
                \$this->queryFilter->apply(\$query, \$filter);

                return \$this->queryPaginator->{$paginate}(\$query, \$pagination, \$sort, {$view}::class);
                PHP,
        ];
    }

    private static function entity(CrudResource $resource, Imports $imports): string
    {
        return $imports->add($resource->entity, (new \ReflectionClass($resource->entity))->getShortName().'Entity');
    }
}
