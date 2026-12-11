<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\OpenApi;

use Ostrel\View\EventListener\ViewListener;
use Symfony\Component\Config\ConfigCacheFactoryInterface;
use Symfony\Component\Config\ConfigCacheInterface;
use Symfony\Component\Config\Resource\ReflectionClassResource;

/**
 * The OpenAPI document, built once and stored in the cache directory (ADR 0014).
 *
 * In debug mode, it is rebuilt when a route or a described class changes.
 *
 * @internal
 */
final readonly class OpenApiDocument
{
    /**
     * @param string $configHash Hash of the configuration the document depends on
     */
    public function __construct(
        private DocumentFactory $factory,
        private ConfigCacheFactoryInterface $cacheFactory,
        private string $cacheDir,
        private string $configHash,
    ) {
    }

    /**
     * The document, as compact JSON.
     */
    public function json(): string
    {
        return $this->load($this->cacheDir);
    }

    public function warmUp(string $cacheDir): void
    {
        $this->load($cacheDir);
    }

    private function load(string $cacheDir): string
    {
        $cache = $this->cacheFactory->cache(
            \sprintf('%s/ostrel/openapi.%s.json', $cacheDir, $this->configHash),
            function (ConfigCacheInterface $cache): void {
                [$document, $classes, $resources] = $this->factory->build();

                foreach ($classes as $class) {
                    $resources[] = new ReflectionClassResource(new \ReflectionClass($class));
                }

                $cache->write(json_encode($document, ViewListener::JSON_ENCODE_OPTIONS | \JSON_THROW_ON_ERROR), $resources);
            },
        );

        $json = file_get_contents($cache->getPath());
        if (false === $json) {
            throw new \RuntimeException(\sprintf('Unable to read the OpenAPI document "%s".', $cache->getPath()));
        }

        return $json;
    }
}
