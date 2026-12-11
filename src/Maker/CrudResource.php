<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Maker;

use Ostrel\Attribute\ApiVersion;

/**
 * The entity exposed by a generated CRUD, and the classes around it.
 *
 * @internal
 */
final readonly class CrudResource
{
    /**
     * @param class-string                           $entity
     * @param string                                 $path        Path of the collection
     * @param string                                 $identifier  Name of the identifier of the entity
     * @param string                                 $requirement Requirement of the identifier in the path, such as "<\d+>"
     * @param non-empty-list<string>                 $sortable
     * @param array<value-of<CrudOperation>, string> $dtos        Full names of the input DTOs and of the filter, by operation
     * @param string                                 $view        Full name of the output DTO
     * @param bool                                   $cursor      Whether the list is paginated by cursor (ADR 0022)
     * @param string|null                            $apiVersion  API version of the routes (ADR 0023)
     */
    public function __construct(
        public string $entity,
        public string $path,
        public string $identifier,
        public string $requirement,
        public array $sortable,
        public array $dtos,
        public string $view,
        public bool $cursor = false,
        public ?string $apiVersion = null,
    ) {
    }

    /**
     * The name of the variable holding the entity, also used in the paths.
     */
    public function variable(): string
    {
        $name = lcfirst((new \ReflectionClass($this->entity))->getShortName());

        // Variables of the generated methods
        return \in_array($name, ['this', 'input', 'filter', 'sort', 'pagination', 'query'], true) ? $name.'Entity' : $name;
    }

    /**
     * The path of an item, relative to the collection: Symfony loads the entity from "{id:book}".
     */
    public function itemPath(): string
    {
        return \sprintf('/{%s:%s%s}', $this->identifier, $this->variable(), $this->requirement);
    }

    /**
     * The #[ApiVersion] attribute of the classes declaring routes, null without version.
     */
    public function apiVersionAttribute(Imports $imports): ?string
    {
        return null !== $this->apiVersion ? \sprintf("#[%s('%s')]", $imports->add(ApiVersion::class), $this->apiVersion) : null;
    }

    /**
     * The other arguments of the #[GetList] attribute.
     */
    public function listArguments(): string
    {
        return \sprintf("%ssortable: ['%s'], defaultSort: '%s'", $this->cursor ? "pagination: 'cursor', " : '', implode("', '", $this->sortable), $this->identifier);
    }
}
