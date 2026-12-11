<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Error\EventListener;

use Ostrel\Error\ProblemInstances;
use Ostrel\Error\ProblemScope;
use Ostrel\Error\ProblemSource;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Applies the status of #[Problem] and resolves the problem instance,
 * before Symfony logs the exception (ADR 0010).
 *
 * @internal
 */
final readonly class ProblemExceptionListener implements EventSubscriberInterface
{
    /**
     * @param array<class-string, array{status_code?: int|null}> $exceptionsMapping The "framework.exceptions" configuration, which takes precedence
     */
    public function __construct(
        private ProblemScope $scope,
        private ProblemInstances $instances,
        private array $exceptionsMapping = [],
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            // ErrorListener logs at 0
            KernelEvents::EXCEPTION => ['onKernelException', 1],
        ];
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();

        if (!$exception instanceof HttpExceptionInterface && !$this->isMapped($exception)) {
            $status = ProblemSource::attribute($exception::class)?->status;
            if (null !== $status) {
                $event->setThrowable($exception = HttpException::fromStatusCode($status, $exception->getMessage(), $exception));
            }
        }

        if ($this->scope->matches($event->getRequest())) {
            $this->instances->assign($exception);
        }
    }

    private function isMapped(\Throwable $exception): bool
    {
        foreach ($this->exceptionsMapping as $class => $config) {
            if ($exception instanceof $class && null !== ($config['status_code'] ?? null)) {
                return true;
            }
        }

        return false;
    }
}
