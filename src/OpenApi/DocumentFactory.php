<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\OpenApi;

use Ostrel\Attribute\ApiDoc;
use Ostrel\Attribute\GetList;
use Ostrel\Attribute\HttpMethodRoute;
use Ostrel\Error\ProblemSource;
use Ostrel\Pagination\PaginationSettings;
use Ostrel\Routing\ApiVersioning;
use Ostrel\View\EntityDetector;
use Symfony\Component\Config\Resource\ResourceInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\MapUploadedFile;
use Symfony\Component\HttpKernel\Attribute\Serialize;
use Symfony\Component\HttpKernel\Exception\ConcurrentRequestHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\TypeInfo\Type;
use Symfony\Component\TypeInfo\Type\BuiltinType;
use Symfony\Component\TypeInfo\Type\CollectionType;
use Symfony\Component\TypeInfo\Type\GenericType;
use Symfony\Component\TypeInfo\Type\NullableType;
use Symfony\Component\TypeInfo\Type\ObjectType;
use Symfony\Component\TypeInfo\TypeIdentifier;
use Symfony\Component\TypeInfo\TypeResolver\TypeResolver;
use Symfony\Component\TypeInfo\TypeResolver\TypeResolverInterface;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Builds the OpenAPI document of the Ostrel routes (ADR 0014).
 *
 * @internal
 */
final readonly class DocumentFactory
{
    public const string OPENAPI_VERSION = '3.1.2';

    private const array MEDIA_TYPES = ['json' => 'application/json', 'xml' => 'application/xml'];

    private const array PROBLEM_MEDIA_TYPES = ['json' => 'application/problem+json', 'xml' => 'application/problem+xml'];

    private const array PROBLEM_MEMBERS = ['type', 'title', 'status', 'detail', 'instance'];

    /**
     * Statuses of the HTTP exceptions of Symfony that cannot be built without arguments.
     */
    private const array FIXED_STATUSES = [
        UnauthorizedHttpException::class => Response::HTTP_UNAUTHORIZED,
        MethodNotAllowedHttpException::class => Response::HTTP_METHOD_NOT_ALLOWED,
        ConcurrentRequestHttpException::class => Response::HTTP_CONFLICT,
    ];

    private TypeResolverInterface $typeResolver;

    /**
     * @param list<string>                                       $formats            Enabled response formats
     * @param array<string, mixed>                               $info               The OpenAPI "info" object
     * @param iterable<OpenApiProcessorInterface>                $processors
     * @param array<class-string, array{status_code?: int|null}> $exceptionsMapping  The "framework.exceptions" configuration
     * @param bool                                               $problems           Whether errors are rendered as problems ("ostrel.errors", ADR 0015)
     * @param list<string>                                       $deprecatedVersions API versions whose operations are deprecated (ADR 0023)
     */
    public function __construct(
        private RouterInterface $router,
        private ?ValidatorInterface $validator,
        private PaginationSettings $pagination,
        private string $sortParameter,
        private array $formats,
        private array $info,
        private iterable $processors = [],
        private array $exceptionsMapping = [],
        private bool $problems = true,
        ?TypeResolverInterface $typeResolver = null,
        private EntityDetector $entities = new EntityDetector(),
        private array $deprecatedVersions = [],
    ) {
        $this->typeResolver = $typeResolver ?? TypeResolver::create();
    }

    /**
     * The API versions of the Ostrel routes, empty when #[ApiVersion] is not used (ADR 0023).
     *
     * @return array{list<string>, array<ResourceInterface>} The versions and the routing resources they were read from
     */
    public function versions(): array
    {
        $routes = $this->router->getRouteCollection();
        $versions = [];
        foreach ($routes->all() as $route) {
            $version = $route->getDefault(ApiVersioning::VERSION_DEFAULT);
            if (\is_string($version) && \array_key_exists(HttpMethodRoute::STATUS_DEFAULT, $route->getDefaults())) {
                $versions[$version] = true;
            }
        }
        $versions = array_keys($versions);
        sort($versions);

        return [array_map(strval(...), $versions), $routes->getResources()];
    }

    /**
     * Without version, the document describes the routes without version. With
     * a version, it adds the routes of the version (ADR 0023).
     *
     * @return array{array<string, mixed>, list<class-string>, array<ResourceInterface>} The document, the classes and the routing resources it was built from
     */
    public function build(?string $version = null): array
    {
        $schemas = new SchemaFactory($this->typeResolver, $this->validator, new DocBlock(), new ConstraintTranslator());
        // Without problems, errors keep their status only
        $problem = $this->problems ? $schemas->define('Problem', self::problemSchema()) : ['$ref' => SchemaFactory::REF_PREFIX.'Problem'];
        $context = new OperationContext($schemas, new DocBlock(), $problem);

        $routes = $this->router->getRouteCollection();
        $paths = [];
        // Name of the route describing each path and method
        $owners = [];
        $partial = [];
        foreach ($routes->all() as $name => $route) {
            if (!\array_key_exists(HttpMethodRoute::STATUS_DEFAULT, $route->getDefaults()) || null === $method = self::controller($route)) {
                continue;
            }
            $routeVersion = $route->getDefault(ApiVersioning::VERSION_DEFAULT);
            if (null !== $routeVersion && $version !== $routeVersion) {
                continue;
            }

            $dto = self::dto($route);
            if (true === self::apiDoc(null !== $dto ? [$dto, $method->getDeclaringClass(), $method] : [$method->getDeclaringClass(), $method])->hidden) {
                continue;
            }

            $operation = $this->operation($name, $route, $method, $context);
            if (\in_array($routeVersion, $this->deprecatedVersions, true)) {
                $operation['deprecated'] = true;
            }
            foreach ($route->getMethods() as $httpMethod) {
                // Routes differing by their host or condition only: the document can describe one operation per path and method
                if (null !== $other = $owners[$route->getPath()][$httpMethod] ?? null) {
                    throw new \LogicException(\sprintf('The routes "%s" and "%s" share the path "%s" and the method %s: the OpenAPI document can only describe one of them. Leave one out with #[ApiDoc(hidden: true)].', $other, $name, $route->getPath(), $httpMethod));
                }
                $owners[$route->getPath()][$httpMethod] = $name;
                $paths[$route->getPath()][strtolower($httpMethod)] = $operation;
            }
            if (self::isPartial($route) && null !== $payload = self::payload($method)) {
                $partial[$route->getPath()] = $payload;
            }
        }
        // Once the classes used as a whole are known (ADR 0018)
        foreach ($partial as $path => [$parameter, $class, $mapping]) {
            $paths[$path]['patch']['requestBody'] = $this->requestBody($parameter, $mapping, $schemas->forPartialClass($class, self::groups($mapping->validationGroups)));
        }
        ksort($paths);

        $document = [
            'openapi' => self::OPENAPI_VERSION,
            'info' => array_filter($this->info, static fn (mixed $value): bool => null !== $value),
            'paths' => [] !== $paths ? $paths : new \stdClass(),
            'components' => ['schemas' => $schemas->components()],
        ];

        foreach ($this->processors as $processor) {
            $schemas->read($processor::class);
            $document = $processor->process($document);
        }

        return [$document, $schemas->classes(), $routes->getResources()];
    }

    /**
     * @return array<string, mixed>
     */
    private function operation(string $name, Route $route, \ReflectionMethod $method, OperationContext $context): array
    {
        $schemas = $context->schemas;
        $defaults = $route->getDefaults();
        $dto = self::dto($route);
        $schemas->read($method->class);
        if (null !== $dto) {
            $schemas->read($dto->name);
        }

        $apiDoc = self::apiDoc(null !== $dto ? [$dto, $method->getDeclaringClass(), $method] : [$method->getDeclaringClass(), $method]);
        $docComment = $dto?->getDocComment() ?: $method->getDocComment();
        [$summary, $description] = $context->docBlock->text($docComment);
        $tagSource = $dto ?? $method->getDeclaringClass();

        $operation = array_filter([
            'operationId' => $name,
            'tags' => $apiDoc->tags ?? [preg_replace('/Controller$/', '', $tagSource->getShortName()) ?: $tagSource->getShortName()],
            'summary' => $apiDoc->summary ?? $summary,
            'description' => $apiDoc->description ?? $description,
            'deprecated' => ($apiDoc->deprecated ?? $context->docBlock->isDeprecated($docComment)) ?: null,
        ], static fn (mixed $value): bool => null !== $value);

        $formats = \is_string($defaults['_format'] ?? null) ? [$defaults['_format']] : $this->formats;
        // Problem schemas by status
        /** @var array<int, list<array<string, mixed>>> $problems */
        $problems = [];
        $generic = $context->problem;
        if (!\is_string($defaults['_format'] ?? null)) {
            $problems[Response::HTTP_NOT_ACCEPTABLE][] = $generic;
        }

        $entities = EntityArgument::all($route, $method, $this->entities);
        foreach ($entities as $entity) {
            $schemas->read($entity->class);
            if (!$entity->nullable) {
                $problems[Response::HTTP_NOT_FOUND][] = $generic;
            }
        }

        $parameters = $this->pathParameters($route, $method, $entities, $context);

        if (null !== $payload = self::payload($method)) {
            [$parameter, $class, $mapping] = $payload;
            // The body of a partial update is set by build(), here to keep the order of the keys
            $operation['requestBody'] = self::isPartial($route) ? [] : $this->requestBody($parameter, $mapping, $schemas->forClass($class, self::groups($mapping->validationGroups)));
            $problems[Response::HTTP_BAD_REQUEST][] = $generic;
            $problems[Response::HTTP_UNSUPPORTED_MEDIA_TYPE][] = $generic;
            $problems[$mapping->validationFailedStatusCode][] = $generic;
        } elseif (null !== $upload = self::uploadedFiles($method)) {
            [$operation['requestBody'], $statuses] = $upload;
            foreach ($statuses as $status) {
                $problems[$status][] = $generic;
            }
        }

        foreach ($method->getParameters() as $parameter) {
            $type = $parameter->getType();
            $class = $type instanceof \ReflectionNamedType && class_exists($type->getName()) ? $type->getName() : null;

            if (null !== $class && null !== $mapping = ($parameter->getAttributes(MapQueryString::class, \ReflectionAttribute::IS_INSTANCEOF)[0] ?? null)?->newInstance()) {
                $optional = $parameter->allowsNull() || $parameter->isDefaultValueAvailable();
                $parameters = [...$parameters, ...$this->queryParameters($class, $mapping->key ?? '', self::groups($mapping->validationGroups), $optional, $context)];
                $problems[$mapping->validationFailedStatusCode][] = $generic;
            }
        }

        $list = $defaults[GetList::LIST_DEFAULT] ?? null;
        if (\is_array($list)) {
            $parameters = [...$parameters, ...$this->listParameters($list)];
            if (false !== ($list['pagination'] ?? true) || [] !== ($list['sortable'] ?? [])) {
                $problems[Response::HTTP_BAD_REQUEST][] = $generic;
            }
        }

        if ([] !== $parameters) {
            $operation['parameters'] = $parameters;
        }

        $responses = $this->successResponses($route, $method, $formats, $context);

        foreach ($apiDoc->problems as $exception) {
            $problems[$this->problemStatus($exception, $method)][] = $this->problems ? $this->exceptionSchema($exception, $context) : $generic;
        }

        ksort($problems);
        foreach ($problems as $status => $declared) {
            $declared = array_values(array_unique($declared, \SORT_REGULAR));
            $responses[(string) $status] ??= !$this->problems ? ['description' => Response::$statusTexts[$status] ?? 'Error'] : [
                'description' => Response::$statusTexts[$status] ?? 'Error',
                // Specific problems also match the generic one: anyOf, not oneOf
                'content' => self::content($formats, self::PROBLEM_MEDIA_TYPES, 1 === \count($declared) ? $declared[0] : ['anyOf' => $declared]),
            ];
        }

        ksort($responses);
        $operation['responses'] = $responses;

        return $operation;
    }

    private static function isPartial(Route $route): bool
    {
        return [Request::METHOD_PATCH] === $route->getMethods();
    }

    /**
     * The parameter mapped from the request body, its class and its mapping.
     *
     * @return array{\ReflectionParameter, class-string, MapRequestPayload}|null
     */
    private static function payload(\ReflectionMethod $method): ?array
    {
        foreach ($method->getParameters() as $parameter) {
            $type = $parameter->getType();
            $mapping = $parameter->getAttributes(MapRequestPayload::class, \ReflectionAttribute::IS_INSTANCEOF)[0] ?? null;
            if (null !== $mapping && $type instanceof \ReflectionNamedType && class_exists($type->getName())) {
                return [$parameter, $type->getName(), $mapping->newInstance()];
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed>|\stdClass $schema
     *
     * @return array<string, mixed>
     */
    private function requestBody(\ReflectionParameter $parameter, MapRequestPayload $mapping, array|\stdClass $schema): array
    {
        $accepted = null !== $mapping->acceptFormat ? array_values((array) $mapping->acceptFormat) : $this->formats;

        return [
            'required' => !$parameter->allowsNull() && !$parameter->isDefaultValueAvailable(),
            'content' => self::content($accepted, self::MEDIA_TYPES, $schema),
        ];
    }

    /**
     * The multipart request body of the files mapped by #[MapUploadedFile], null without such a file.
     *
     * @return array{array<string, mixed>, list<int>}|null The request body and the statuses of the validation failures
     */
    private static function uploadedFiles(\ReflectionMethod $method): ?array
    {
        $file = ['type' => 'string', 'contentMediaType' => 'application/octet-stream'];
        $properties = [];
        $required = [];
        $encoding = [];
        $statuses = [];

        foreach ($method->getParameters() as $parameter) {
            $mapping = ($parameter->getAttributes(MapUploadedFile::class, \ReflectionAttribute::IS_INSTANCEOF)[0] ?? null)?->newInstance();
            if (null === $mapping) {
                continue;
            }

            $name = $mapping->name ?? $parameter->name;
            $type = $parameter->getType();
            $properties[$name] = $type instanceof \ReflectionNamedType && 'array' === $type->getName() ? ['type' => 'array', 'items' => $file] : $file;
            if (!$parameter->allowsNull() && !$parameter->isDefaultValueAvailable()) {
                $required[] = $name;
            }

            $mediaTypes = [];
            foreach (\is_array($mapping->constraints) ? $mapping->constraints : array_filter([$mapping->constraints]) as $constraint) {
                if ($constraint instanceof File) {
                    $mediaTypes = [...$mediaTypes, ...array_filter((array) $constraint->mimeTypes, \is_string(...))];
                }
            }
            if ([] !== $mediaTypes) {
                $encoding[$name] = ['contentType' => implode(', ', $mediaTypes)];
            }
            $statuses[] = $mapping->validationFailedStatusCode;
        }

        if ([] === $properties) {
            return null;
        }

        $schema = array_filter(['type' => 'object', 'properties' => $properties, 'required' => $required], static fn (mixed $value): bool => [] !== $value);

        return [[
            'required' => [] !== $required,
            'content' => ['multipart/form-data' => array_filter(['schema' => $schema, 'encoding' => $encoding], static fn (mixed $value): bool => [] !== $value)],
        ], array_values(array_unique($statuses))];
    }

    /**
     * @param list<string> $formats
     *
     * @return array<int|string, array<string, mixed>>
     */
    private function successResponses(Route $route, \ReflectionMethod $method, array $formats, OperationContext $context): array
    {
        $schemas = $context->schemas;
        $defaults = $route->getDefaults();
        $serialize = ($method->getAttributes(Serialize::class)[0] ?? null)?->newInstance();
        $status = \is_int($defaults[HttpMethodRoute::STATUS_DEFAULT] ?? null) ? $defaults[HttpMethodRoute::STATUS_DEFAULT] : $serialize?->code;
        $type = $method->hasReturnType() ? $schemas->resolve($method) : Type::mixed();
        $map = $serialize?->map;

        $list = $defaults[GetList::LIST_DEFAULT] ?? null;
        if (\is_array($list)) {
            $item = null !== $map ? $schemas->forClass($map) : $schemas->forType(self::itemType($type));
            $status ??= Response::HTTP_OK;

            return [(string) $status => $this->collectionResponse($status, $item, $list['pagination'] ?? true, $formats, $context)];
        }

        $base = $type instanceof NullableType ? $type->getWrappedType() : $type;
        if ($base instanceof ObjectType && is_a($base->getClassName(), Response::class, true)) {
            $status ??= Response::HTTP_OK;

            return [(string) $status => ['description' => Response::$statusTexts[$status] ?? 'Response']];
        }

        if ($type instanceof BuiltinType && \in_array($type->getTypeIdentifier(), [TypeIdentifier::VOID, TypeIdentifier::NULL, TypeIdentifier::NEVER], true)) {
            $status ??= Response::HTTP_NO_CONTENT;

            return [(string) $status => ['description' => Response::$statusTexts[$status] ?? 'Response']];
        }

        $responses = [];
        $code = $status ?? Response::HTTP_OK;
        $schema = null !== $map ? $schemas->forClass($map) : $schemas->forType($base);
        $responses[(string) $code] = [
            'description' => Response::$statusTexts[$code] ?? 'Response',
            'content' => self::content($formats, self::MEDIA_TYPES, $schema),
        ];
        if (null === $status && $type instanceof NullableType) {
            $responses[(string) Response::HTTP_NO_CONTENT] = ['description' => Response::$statusTexts[Response::HTTP_NO_CONTENT]];
        }

        return $responses;
    }

    /**
     * @param array<string, mixed>|\stdClass $item
     * @param mixed                          $pagination Pagination mode of the route: true, false or "cursor"
     * @param list<string>                   $formats
     *
     * @return array<string, mixed>
     */
    private function collectionResponse(int $status, array|\stdClass $item, mixed $pagination, array $formats, OperationContext $context): array
    {
        $schema = ['type' => 'object', 'properties' => ['items' => ['type' => 'array', 'items' => $item]], 'required' => ['items']];
        $response = ['description' => Response::$statusTexts[$status] ?? 'Response'];

        $link = ['type' => 'string', 'format' => 'uri-reference'];
        if ('cursor' === $pagination) {
            $schema['properties']['pagination'] = $context->schemas->define('CursorCollectionPagination', [
                'type' => 'object',
                'properties' => ['itemsPerPage' => ['type' => 'integer', 'minimum' => 1]],
                'required' => ['itemsPerPage'],
            ]);
            $schema['properties']['links'] = $context->schemas->define('CursorCollectionLinks', [
                'type' => 'object',
                'properties' => ['self' => $link, 'first' => $link, 'prev' => $link, 'next' => $link],
                'required' => ['self', 'first'],
            ]);
            $schema['required'] = ['items', 'pagination', 'links'];
            $response['headers'] = ['Link' => ['description' => 'RFC 8288 links to the first, previous and next pages.', 'schema' => ['type' => 'string']]];
        } elseif (true === $pagination) {
            $schema['properties']['pagination'] = $context->schemas->define('CollectionPagination', [
                'type' => 'object',
                'properties' => [
                    'page' => ['type' => 'integer', 'minimum' => 1],
                    'itemsPerPage' => ['type' => 'integer', 'minimum' => 1],
                    'totalItems' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Absent when the total is not counted.'],
                    'totalPages' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Absent when the total is not counted.'],
                ],
                'required' => ['page', 'itemsPerPage'],
            ]);
            $schema['properties']['links'] = $context->schemas->define('CollectionLinks', [
                'type' => 'object',
                'properties' => ['self' => $link, 'first' => $link, 'prev' => $link, 'next' => $link, 'last' => $link],
                'required' => ['self', 'first'],
            ]);
            $schema['required'] = ['items', 'pagination', 'links'];
            $response['headers'] = ['Link' => ['description' => 'RFC 8288 links to the first, previous, next and last pages.', 'schema' => ['type' => 'string']]];
        }

        $response['content'] = self::content($formats, self::MEDIA_TYPES, $schema);

        return $response;
    }

    /**
     * @param list<EntityArgument> $entities
     *
     * @return list<array<string, mixed>>
     */
    private function pathParameters(Route $route, \ReflectionMethod $method, array $entities, OperationContext $context): array
    {
        $arguments = [];
        foreach ($method->getParameters() as $parameter) {
            $arguments[$parameter->name] = $parameter;
        }

        $parameters = [];
        foreach ($route->compile()->getPathVariables() as $variable) {
            if (!\is_string($variable)) {
                continue;
            }
            $argument = $arguments[$variable] ?? null;
            $schema = ['type' => 'string'];
            $property = null;
            foreach ($entities as $entity) {
                $property ??= $entity->property($variable);
            }
            $typed = $property ?? $argument;
            if (null !== $typed && $typed->hasType()) {
                $type = $context->schemas->resolve($typed);
                $resolved = $context->schemas->forType($type instanceof NullableType ? $type->getWrappedType() : $type);
                $schema = \is_array($resolved) && \is_string($resolved['type'] ?? null) ? $resolved : $schema;
            }

            if ('string' === $schema['type'] && null !== $requirement = $route->getRequirement($variable)) {
                $schema['pattern'] = '^(?:'.$requirement.')$';
            }

            $parameters[] = array_filter([
                'name' => $variable,
                'in' => 'path',
                'required' => true,
                'description' => null !== $argument ? $context->docBlock->parameter($method->getDocComment(), $variable) : null,
                'schema' => $schema,
            ], static fn (mixed $value): bool => null !== $value);
        }

        return $parameters;
    }

    /**
     * The properties of a filter DTO, nested ones in the bracket notation.
     *
     * @param class-string $class
     * @param list<string> $groups
     *
     * @return list<array<string, mixed>>
     */
    private function queryParameters(string $class, string $prefix, array $groups, bool $optional, OperationContext $context): array
    {
        $context->schemas->read($class);
        $parameters = [];

        foreach (SchemaFactory::properties($class) as $property) {
            $name = '' === $prefix ? $property->name : $prefix.'['.$property->name.']';
            $type = $context->schemas->resolve($property);
            $base = $type instanceof NullableType ? $type->getWrappedType() : $type;

            if ($base instanceof ObjectType && SchemaFactory::isDto($base->getClassName())) {
                $parameters = [...$parameters, ...$this->queryParameters($base->getClassName(), $name, $groups, $optional || $type->isNullable(), $context)];

                continue;
            }

            [$schema, $required] = $context->schemas->forProperty($property, $groups);
            $schema = $schema instanceof \stdClass ? $schema : self::withoutNull($schema);
            $description = \is_array($schema) && \is_string($schema['description'] ?? null) ? $schema['description'] : null;
            if (\is_array($schema)) {
                unset($schema['description']);
            }

            if (\is_array($schema) && 'array' === ($schema['type'] ?? null)) {
                $name .= '[]';
            }

            $parameters[] = array_filter([
                'name' => $name,
                'in' => 'query',
                'required' => $required && !$optional,
                'description' => $description,
                'schema' => [] !== $schema ? $schema : new \stdClass(),
            ], static fn (mixed $value): bool => null !== $value);
        }

        return $parameters;
    }

    /**
     * @param array<array-key, mixed> $list The settings of a #[GetList] route
     *
     * @return list<array<string, mixed>>
     */
    private function listParameters(array $list): array
    {
        $parameters = [];

        $mode = $list['pagination'] ?? true;
        if (false !== $mode) {
            $itemsPerPage = \is_int($list['itemsPerPage'] ?? null) ? $list['itemsPerPage'] : $this->pagination->itemsPerPage;
            $max = $this->pagination->maxItemsPerPage;
            $parameters[] = 'cursor' === $mode ? [
                'name' => $this->pagination->cursorParameter,
                'in' => 'query',
                'required' => false,
                'description' => 'Opaque position given by the links of the previous response; the first page without it.',
                'schema' => ['type' => 'string', 'minLength' => 1],
            ] : [
                'name' => $this->pagination->pageParameter,
                'in' => 'query',
                'required' => false,
                'description' => 'Page number.',
                'schema' => ['type' => 'integer', 'minimum' => 1, 'default' => 1],
            ];
            $parameters[] = [
                'name' => $this->pagination->itemsPerPageParameter,
                'in' => 'query',
                'required' => false,
                'description' => false !== $max ? \sprintf('Page size, lowered to %d when larger.', $max) : 'Page size.',
                'schema' => ['type' => 'integer', 'minimum' => 1, 'default' => false !== $max ? min($itemsPerPage, $max) : $itemsPerPage],
            ];
        }

        $sortable = \is_array($list['sortable'] ?? null) ? array_values(array_filter($list['sortable'], \is_string(...))) : [];
        if ([] !== $sortable) {
            $values = [];
            foreach ($sortable as $field) {
                $values[] = $field;
                $values[] = '-'.$field;
            }

            $schema = ['type' => 'array', 'items' => ['type' => 'string', 'enum' => $values], 'uniqueItems' => true];
            if (\is_string($list['defaultSort'] ?? null)) {
                $schema['default'] = explode(',', $list['defaultSort']);
            }

            $parameters[] = [
                'name' => $this->sortParameter,
                'in' => 'query',
                'required' => false,
                'description' => 'Comma-separated fields to sort on, descending when prefixed with "-".',
                'style' => 'form',
                'explode' => false,
                'schema' => $schema,
            ];
        }

        return $parameters;
    }

    /**
     * The status of an exception: "framework.exceptions", then #[Problem], then the exception itself.
     *
     * @param class-string<\Throwable> $exception
     * @param \ReflectionMethod        $method    The controller declaring the exception in #[ApiDoc]
     */
    private function problemStatus(string $exception, \ReflectionMethod $method): int
    {
        foreach ($this->exceptionsMapping as $class => $config) {
            if (is_a($exception, $class, true) && null !== ($config['status_code'] ?? null)) {
                return $config['status_code'];
            }
        }

        $status = ProblemSource::attribute($exception)->status ?? self::httpStatus($exception);
        // An HTTP exception built with its status, such as UnauthorizedHttpException, would be described as a 500
        if (null === $status && is_a($exception, HttpExceptionInterface::class, true)) {
            throw new \LogicException(\sprintf('The status of the exception "%s", declared in the #[ApiDoc] of "%s::%s()", cannot be known without building it: set it with #[Problem(status: ...)] on the exception, or under "framework.exceptions".', $exception, $method->class, $method->name));
        }

        return $status ?? Response::HTTP_INTERNAL_SERVER_ERROR;
    }

    /**
     * The schema of the problem of an exception.
     *
     * @param class-string<\Throwable> $exception
     *
     * @return array<string, mixed>
     */
    private function exceptionSchema(string $exception, OperationContext $context): array
    {
        $context->schemas->read($exception);
        $attribute = ProblemSource::attribute($exception);
        if (null === $attribute) {
            return $context->problem;
        }

        $properties = [];
        if (null !== $attribute->type) {
            $properties['type'] = ['const' => $attribute->type];
        }
        if (null !== $attribute->title) {
            $properties['title'] = ['const' => $attribute->title];
        }

        $required = [];
        foreach (SchemaFactory::properties($exception) as $property) {
            if (\in_array($property->name, self::PROBLEM_MEMBERS, true)) {
                continue;
            }
            [$properties[$property->name], $isRequired] = $context->schemas->forProperty($property);
            if ($isRequired) {
                $required[] = $property->name;
            }
        }

        if ([] === $properties) {
            return $context->problem;
        }

        $extension = ['type' => 'object', 'properties' => $properties];
        if ([] !== $required) {
            $extension['required'] = $required;
        }

        return $context->schemas->defineFor($exception, ['allOf' => [$context->problem, $extension]]);
    }

    /**
     * The status of an HTTP exception that can be built without arguments.
     *
     * @param class-string<\Throwable> $exception
     */
    private static function httpStatus(string $exception): ?int
    {
        if (!is_a($exception, HttpExceptionInterface::class, true)) {
            return null;
        }

        $reflection = new \ReflectionClass($exception);
        if (!$reflection->isInstantiable() || 0 !== ($reflection->getConstructor()?->getNumberOfRequiredParameters() ?? 0)) {
            foreach (self::FIXED_STATUSES as $class => $status) {
                if (is_a($exception, $class, true)) {
                    return $status;
                }
            }

            return null;
        }

        return $reflection->newInstance()->getStatusCode();
    }

    /**
     * Merges the #[ApiDoc] of the given classes and method, the last ones taking precedence.
     *
     * @param list<\ReflectionClass<object>|\ReflectionMethod> $sources
     */
    private static function apiDoc(array $sources): ApiDoc
    {
        $merged = ['summary' => null, 'description' => null, 'tags' => null, 'deprecated' => null, 'hidden' => null];
        $problems = [];

        foreach ($sources as $source) {
            $apiDoc = ($source->getAttributes(ApiDoc::class)[0] ?? null)?->newInstance();
            if (null === $apiDoc) {
                continue;
            }

            foreach (array_keys($merged) as $property) {
                $merged[$property] = $apiDoc->{$property} ?? $merged[$property];
            }
            $problems = [...$problems, ...$apiDoc->problems];
        }

        /** @var list<string>|null $tags */
        $tags = $merged['tags'];

        return new ApiDoc(
            \is_string($merged['summary']) ? $merged['summary'] : null,
            \is_string($merged['description']) ? $merged['description'] : null,
            $tags,
            \is_bool($merged['deprecated']) ? $merged['deprecated'] : null,
            array_values(array_unique($problems)),
            \is_bool($merged['hidden']) ? $merged['hidden'] : null,
        );
    }

    /**
     * The input DTO declaring the route, if any (ADR 0008).
     *
     * @return \ReflectionClass<object>|null
     */
    private static function dto(Route $route): ?\ReflectionClass
    {
        $dto = $route->getDefault(HttpMethodRoute::DTO_DEFAULT);

        return \is_string($dto) && class_exists($dto) ? new \ReflectionClass($dto) : null;
    }

    private static function controller(Route $route): ?\ReflectionMethod
    {
        $controller = $route->getDefault('_controller');
        if (!\is_string($controller)) {
            return null;
        }

        [$class, $method] = str_contains($controller, '::') ? explode('::', $controller, 2) : [$controller, '__invoke'];

        return class_exists($class) && method_exists($class, $method) ? new \ReflectionMethod($class, $method) : null;
    }

    /**
     * The type of the items of a collection: the last type parameter of a generic, or the values of a collection.
     *
     * @param Type<mixed> $type
     *
     * @return Type<mixed>
     */
    private static function itemType(Type $type): Type
    {
        $type = $type instanceof NullableType ? $type->getWrappedType() : $type;

        return match (true) {
            $type instanceof CollectionType => $type->getCollectionValueType(),
            $type instanceof GenericType => $type->getVariableTypes()[\count($type->getVariableTypes()) - 1],
            default => Type::mixed(),
        };
    }

    /**
     * The static validation groups of a mapping attribute, "Default" otherwise.
     *
     * @return list<string>
     */
    private static function groups(mixed $groups): array
    {
        if (\is_string($groups)) {
            return [$groups];
        }
        if (\is_array($groups) && [] !== $groups && array_all($groups, \is_string(...))) {
            return array_values(array_filter($groups, \is_string(...)));
        }

        // Dynamic groups (closures, expressions, sequences) cannot be described
        return ['Default'];
    }

    /**
     * @param list<string>                   $formats
     * @param array<string, string>          $mediaTypes
     * @param array<string, mixed>|\stdClass $schema
     *
     * @return array<string, array{schema: array<string, mixed>|\stdClass}>
     */
    private static function content(array $formats, array $mediaTypes, array|\stdClass $schema): array
    {
        $content = [];
        foreach ($formats as $format) {
            $content[$mediaTypes[$format] ?? Request::getMimeTypes($format)[0] ?? 'application/octet-stream'] = ['schema' => $schema];
        }

        return $content;
    }

    /**
     * @param array<string, mixed> $schema
     *
     * @return array<string, mixed>
     */
    private static function withoutNull(array $schema): array
    {
        if (\is_array($schema['anyOf'] ?? null) && 2 === \count($schema['anyOf']) && \in_array(['type' => 'null'], $schema['anyOf'], true)) {
            $other = array_values(array_filter($schema['anyOf'], static fn (mixed $member): bool => ['type' => 'null'] !== $member))[0] ?? [];
            /** @var array<string, mixed> $other */
            $other = \is_array($other) ? $other : [];

            return $other;
        }

        if (\is_array($schema['type'] ?? null)) {
            $types = array_values(array_filter($schema['type'], static fn (mixed $type): bool => 'null' !== $type));
            $schema['type'] = 1 === \count($types) ? $types[0] : $types;
            if (\is_array($schema['enum'] ?? null)) {
                $schema['enum'] = array_values(array_filter($schema['enum'], static fn (mixed $value): bool => null !== $value));
            }
        }

        return $schema;
    }

    /**
     * RFC 9457 members (ADR 0010); extension members are allowed.
     *
     * @return array<string, mixed>
     */
    private static function problemSchema(): array
    {
        return [
            'type' => 'object',
            'description' => 'RFC 9457 problem details.',
            'properties' => [
                'type' => ['type' => 'string', 'format' => 'uri-reference', 'default' => 'about:blank'],
                'title' => ['type' => 'string'],
                'status' => ['type' => 'integer'],
                'detail' => ['type' => 'string'],
                'instance' => ['type' => 'string'],
            ],
            'required' => ['type', 'title', 'status'],
        ];
    }
}
