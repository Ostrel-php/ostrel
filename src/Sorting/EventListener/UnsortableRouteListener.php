<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Sorting\EventListener;

use Ostrel\Attribute\GetList;
use Ostrel\Sorting\Exception\InvalidSortException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Rejects a sort parameter sent to a #[GetList] route without sortable fields,
 * rather than ignoring it (ADR 0013).
 *
 * @internal
 */
final readonly class UnsortableRouteListener implements EventSubscriberInterface
{
    public function __construct(
        private string $parameter = 'sort',
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            // After the firewall (8), like the format negotiation (7)
            KernelEvents::REQUEST => ['onKernelRequest', 6],
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $list = $request->attributes->get(GetList::LIST_DEFAULT);

        if (\is_array($list) && [] === ($list['sortable'] ?? []) && $request->query->has($this->parameter)) {
            throw new InvalidSortException(\sprintf('The route does not support sorting: remove the query parameter "%s".', $this->parameter));
        }
    }
}
