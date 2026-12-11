<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Profiler;

use Ostrel\Attribute\GetList;
use Ostrel\Attribute\HttpMethodRoute;
use Ostrel\Error\ProblemScope;
use Ostrel\Error\ProblemSource;
use Ostrel\Pagination\ArgumentResolver\PaginationValueResolver;
use Ostrel\Pagination\CursorPage;
use Ostrel\Pagination\CursorPagination;
use Ostrel\Pagination\Page;
use Ostrel\Pagination\Pagination;
use Ostrel\Routing\ApiVersioning;
use Ostrel\Sorting\Sort;
use Ostrel\View\EventListener\FormatNegotiationListener;
use Ostrel\View\FormatNegotiator;
use Ostrel\View\StatusSource;
use Symfony\Bundle\FrameworkBundle\DataCollector\AbstractDataCollector;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\Serialize;
use Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\ViewEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Serializer\Encoder\XmlEncoder;
use Symfony\Component\Serializer\Exception\UnexpectedValueException;
use Symfony\Component\VarDumper\Cloner\Data;
use Symfony\Component\VarDumper\Cloner\VarCloner;

/**
 * Data of the Ostrel profiler panel (ADR 0016).
 *
 * Only registered with the profiler. What the request and the response do
 * not hold is captured from the kernel events, and forgotten with the request.
 *
 * @phpstan-type DeprecationData array{since: string, sunset: string|null, link: string|null}
 * @phpstan-type RouteData array{name: string|null, attribute: string, controller: string|null, dto: string|null, list: array<array-key, mixed>|null, version: string|null, deprecation: DeprecationData|null}
 * @phpstan-type NegotiationData array{accept: string|null, mediaTypes: list<string>, fixed: bool, format: string|null, mediaType: string|null}
 * @phpstan-type StatusData array{code: int, source: string, error: bool}
 * @phpstan-type ResultData array{type: string, map: string|null, value: Data}
 * @phpstan-type PaginationData array{page: int, itemsPerPage: int, totalItems: int|null, totalPages: int|null}
 * @phpstan-type CursorData array{cursor: string|null, itemsPerPage: int, next: bool|null, previous: bool|null}
 * @phpstan-type CollectionData array{pagination: PaginationData|null, cursor: CursorData|null, sort: array<string, string>|null, filters: array<string, Data>}
 * @phpstan-type ProblemData array{members: array<string, string>, exception: string, statusOrigin: string}
 * @phpstan-type Captured array{result?: ResultData, pagination?: PaginationData, cursor?: CursorData, sort?: array<string, string>, filters?: array<string, Data>, exception?: \Throwable}
 *
 * @internal
 */
final class OstrelDataCollector extends AbstractDataCollector implements EventSubscriberInterface
{
    /**
     * Limits of the copied values: a page of results must not bloat the profile.
     */
    private const int MAX_ITEMS = 1000;
    private const int MAX_STRING = 1000;

    private const array PROBLEM_MEMBERS = ['type', 'title', 'detail', 'instance'];

    /**
     * @var \WeakMap<Request, Captured>
     */
    private readonly \WeakMap $captured;

    /**
     * @param bool                                               $viewEnabled        Whether "ostrel.view" is enabled (ADR 0015)
     * @param ProblemScope|null                                  $scope              Null when "ostrel.errors" is disabled
     * @param array<class-string, array{status_code?: int|null}> $exceptionsMapping  The "framework.exceptions" configuration
     * @param array<string, DeprecationData>                     $deprecatedVersions Deprecated API versions, by version (ADR 0023)
     */
    public function __construct(
        private readonly FormatNegotiator $negotiator,
        private readonly bool $viewEnabled = true,
        private readonly ?ProblemScope $scope = null,
        private readonly array $exceptionsMapping = [],
        private readonly array $deprecatedVersions = [],
    ) {
        $this->captured = new \WeakMap();
    }

    public static function getSubscribedEvents(): array
    {
        return [
            // After the query string is mapped (-10100)
            KernelEvents::CONTROLLER_ARGUMENTS => ['onKernelControllerArguments', -20000],
            // Before the view layer (10010), which replaces the result of collections
            KernelEvents::VIEW => ['onKernelView', 10020],
            // Before the exception is converted to an HTTP exception
            KernelEvents::EXCEPTION => ['onKernelException', 2048],
        ];
    }

    public function onKernelControllerArguments(ControllerArgumentsEvent $event): void
    {
        $request = $event->getRequest();
        if (!self::isOstrelRoute($request)) {
            return;
        }

        $arguments = $event->getNamedArguments();
        $captured = $this->captured[$request] ?? [];

        foreach ($event->getControllerReflector()->getParameters() as $parameter) {
            $argument = $arguments[$parameter->name] ?? null;
            if ($argument instanceof Sort) {
                $captured['sort'] = [];
                foreach ($argument as $field) {
                    $captured['sort'][$field->field] = $field->direction->name;
                }
            } elseif ([] !== $parameter->getAttributes(MapQueryString::class, \ReflectionAttribute::IS_INSTANCEOF)) {
                $captured['filters'][$parameter->name] = self::copy($argument);
            }
        }

        $this->captured[$request] = $captured;
    }

    public function onKernelView(ViewEvent $event): void
    {
        $request = $event->getRequest();
        if (!self::isOstrelRoute($request)) {
            return;
        }

        $result = $event->getControllerResult();
        $serialize = $event->controllerMetadata?->getAttributes(Serialize::class)[0] ?? null;
        $captured = $this->captured[$request] ?? [];
        $captured['result'] = [
            'type' => get_debug_type($result),
            'map' => $serialize instanceof Serialize ? $serialize->map : null,
            'value' => self::copy($result),
        ];
        if ($result instanceof Page) {
            $captured['pagination'] = self::pagination($result->pagination, $result->totalItems, $result->totalPages());
        }
        if ($result instanceof CursorPage) {
            $captured['cursor'] = self::cursor($result->pagination, null !== $result->next, null !== $result->previous);
        }

        $this->captured[$request] = $captured;
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        $captured = $this->captured[$event->getRequest()] ?? [];
        $captured['exception'] = $event->getThrowable();

        $this->captured[$event->getRequest()] = $captured;
    }

    public function collect(Request $request, Response $response, ?\Throwable $exception = null): void
    {
        $captured = $this->captured[$request] ?? [];
        $exception = $captured['exception'] ?? $exception;
        $isRoute = self::isOstrelRoute($request);
        $problem = null !== $exception ? $this->problem($request, $response, $exception) : null;

        $this->data = [
            'route' => $isRoute ? $this->route($request) : null,
            'negotiation' => $isRoute && $this->viewEnabled ? $this->negotiation($request, $response) : null,
            'status' => $isRoute || null !== $problem ? self::status($request, $response, $exception) : null,
            'mediaType' => $response->headers->get('Content-Type'),
            'result' => $captured['result'] ?? null,
            'collection' => $isRoute && \is_array($request->attributes->get(GetList::LIST_DEFAULT)) ? self::collection($request, $captured) : null,
            'problem' => $problem,
        ];
    }

    public function getName(): string
    {
        return 'ostrel';
    }

    public static function getTemplate(): string
    {
        return '@Ostrel/profiler/panel.html.twig';
    }

    /**
     * Whether there is something to show: an Ostrel route or a problem.
     */
    public function isRelevant(): bool
    {
        return null !== $this->getStatus();
    }

    /**
     * @return RouteData|null
     */
    public function getRoute(): ?array
    {
        /** @var RouteData|null $route */
        $route = $this->data['route'] ?? null;

        return $route;
    }

    /**
     * @return NegotiationData|null
     */
    public function getNegotiation(): ?array
    {
        /** @var NegotiationData|null $negotiation */
        $negotiation = $this->data['negotiation'] ?? null;

        return $negotiation;
    }

    /**
     * @return StatusData|null
     */
    public function getStatus(): ?array
    {
        /** @var StatusData|null $status */
        $status = $this->data['status'] ?? null;

        return $status;
    }

    /**
     * The Content-Type of the response.
     */
    public function getMediaType(): ?string
    {
        /** @var string|null $mediaType */
        $mediaType = $this->data['mediaType'] ?? null;

        return $mediaType;
    }

    /**
     * The value returned by the controller or handler, null when it returned a response or failed.
     *
     * @return ResultData|null
     */
    public function getResult(): ?array
    {
        /** @var ResultData|null $result */
        $result = $this->data['result'] ?? null;

        return $result;
    }

    /**
     * @return CollectionData|null
     */
    public function getCollection(): ?array
    {
        /** @var CollectionData|null $collection */
        $collection = $this->data['collection'] ?? null;

        return $collection;
    }

    /**
     * @return ProblemData|null
     */
    public function getProblem(): ?array
    {
        /** @var ProblemData|null $problem */
        $problem = $this->data['problem'] ?? null;

        return $problem;
    }

    private static function isOstrelRoute(Request $request): bool
    {
        return $request->attributes->has(HttpMethodRoute::STATUS_DEFAULT);
    }

    /**
     * @return RouteData
     */
    private function route(Request $request): array
    {
        $version = $request->attributes->get(ApiVersioning::VERSION_DEFAULT);
        $version = \is_string($version) ? $version : null;

        $name = $request->attributes->get('_route');
        $controller = $request->attributes->get('_controller');
        $dto = $request->attributes->get(HttpMethodRoute::DTO_DEFAULT);
        $list = $request->attributes->get(GetList::LIST_DEFAULT);
        $method = $request->isMethod('HEAD') ? 'GET' : $request->getMethod();

        return [
            'name' => \is_string($name) ? $name : null,
            'attribute' => \is_array($list) ? 'GetList' : ucfirst(strtolower($method)),
            'controller' => \is_string($controller) ? $controller : null,
            'dto' => \is_string($dto) ? $dto : null,
            'list' => \is_array($list) ? $list : null,
            'version' => $version,
            'deprecation' => null !== $version ? $this->deprecatedVersions[$version] ?? null : null,
        ];
    }

    /**
     * @return NegotiationData
     */
    private function negotiation(Request $request, Response $response): array
    {
        $fixed = $request->attributes->has('_format');
        $mediaType = $request->attributes->get(FormatNegotiationListener::MEDIA_TYPE_ATTRIBUTE);
        $mediaType = \is_string($mediaType) ? $mediaType : null;

        return [
            'accept' => $request->headers->get('Accept'),
            'mediaTypes' => $this->negotiator->getMediaTypes(),
            'fixed' => $fixed,
            // Nothing is selected when no enabled format is acceptable
            'format' => $fixed || null !== $mediaType ? $request->getRequestFormat() : null,
            'mediaType' => $fixed ? $response->headers->get('Content-Type') : $mediaType,
        ];
    }

    /**
     * @return StatusData
     */
    private static function status(Request $request, Response $response, ?\Throwable $exception): array
    {
        $source = $request->attributes->get(StatusSource::ATTRIBUTE);
        $source = match (true) {
            null !== $exception => StatusSource::Error,
            $source instanceof StatusSource => $source,
            default => StatusSource::Response,
        };

        return ['code' => $response->getStatusCode(), 'source' => $source->label(), 'error' => StatusSource::Error === $source];
    }

    /**
     * @param Captured $captured
     *
     * @return CollectionData
     */
    private static function collection(Request $request, array $captured): array
    {
        $pagination = $request->attributes->get(PaginationValueResolver::PAGINATION_ATTRIBUTE);

        return [
            'pagination' => $captured['pagination'] ?? ($pagination instanceof Pagination ? self::pagination($pagination) : null),
            'cursor' => $captured['cursor'] ?? ($pagination instanceof CursorPagination ? self::cursor($pagination) : null),
            'sort' => $captured['sort'] ?? null,
            'filters' => $captured['filters'] ?? [],
        ];
    }

    /**
     * @return PaginationData
     */
    private static function pagination(Pagination $pagination, ?int $totalItems = null, ?int $totalPages = null): array
    {
        return ['page' => $pagination->page, 'itemsPerPage' => $pagination->itemsPerPage, 'totalItems' => $totalItems, 'totalPages' => $totalPages];
    }

    /**
     * @return CursorData
     */
    private static function cursor(CursorPagination $pagination, ?bool $next = null, ?bool $previous = null): array
    {
        return ['cursor' => $pagination->cursor, 'itemsPerPage' => $pagination->itemsPerPage, 'next' => $next, 'previous' => $previous];
    }

    /**
     * The problem as the client received it, null when the error was rendered otherwise.
     *
     * @return ProblemData|null
     */
    private function problem(Request $request, Response $response, \Throwable $exception): ?array
    {
        if (true !== $this->scope?->matches($request)) {
            return null;
        }

        $content = (string) $response->getContent();
        $contentType = (string) $response->headers->get('Content-Type');
        try {
            $problem = match (true) {
                str_starts_with($contentType, 'application/problem+json') => json_decode($content, true),
                str_starts_with($contentType, 'application/problem+xml') => new XmlEncoder()->decode($content, 'xml'),
                default => null,
            };
        } catch (UnexpectedValueException) {
            return null;
        }
        if (!\is_array($problem)) {
            return null;
        }

        $members = [];
        foreach (self::PROBLEM_MEMBERS as $member) {
            if (\is_scalar($problem[$member] ?? null)) {
                $members[$member] = (string) $problem[$member];
            }
        }

        return ['members' => $members, 'exception' => $exception::class, 'statusOrigin' => $this->statusOrigin($response, $exception)];
    }

    private function statusOrigin(Response $response, \Throwable $exception): string
    {
        foreach ($this->exceptionsMapping as $class => $config) {
            if ($exception instanceof $class && null !== ($config['status_code'] ?? null)) {
                return '"framework.exceptions" configuration';
            }
        }

        return match (true) {
            $exception instanceof HttpExceptionInterface => 'The exception itself',
            null !== ProblemSource::attribute($exception::class)?->status => '#[Problem] attribute',
            Response::HTTP_INTERNAL_SERVER_ERROR === $response->getStatusCode() => 'Default 500',
            default => 'The exception itself',
        };
    }

    /**
     * Copies a value with its nested objects, unlike cloneVar(), within limits.
     */
    private static function copy(mixed $value): Data
    {
        $cloner = new VarCloner();
        $cloner->setMaxItems(self::MAX_ITEMS);
        $cloner->setMaxString(self::MAX_STRING);

        return $cloner->cloneVar($value);
    }
}
