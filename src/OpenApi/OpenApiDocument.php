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
     * The document, as compact JSON: of an API version, or of the routes without version (ADR 0023).
     */
    public function json(?string $version = null): string
    {
        return $this->load($this->cacheDir, $version);
    }

    /**
     * The API versions having a document, empty when #[ApiVersion] is not used.
     *
     * @return list<string>
     */
    public function versions(): array
    {
        return $this->loadVersions($this->cacheDir);
    }

    public function warmUp(string $cacheDir): void
    {
        $this->load($cacheDir, null);
        foreach ($this->loadVersions($cacheDir) as $version) {
            $this->load($cacheDir, $version);
        }
    }

    private function load(string $cacheDir, ?string $version): string
    {
        if (null !== $version && !\in_array($version, $this->loadVersions($cacheDir), true)) {
            throw new \InvalidArgumentException(\sprintf('The API has no version "%s".', $version));
        }

        $cache = $this->cacheFactory->cache(
            \sprintf('%s/ostrel/openapi.%s%s.json', $cacheDir, $this->configHash, null !== $version ? '.v'.$version : ''),
            function (ConfigCacheInterface $cache) use ($version): void {
                [$document, $classes, $resources] = $this->factory->build($version);

                foreach ($classes as $class) {
                    $resources[] = new ReflectionClassResource(new \ReflectionClass($class));
                }

                $cache->write(json_encode($document, ViewListener::JSON_ENCODE_OPTIONS | \JSON_THROW_ON_ERROR), $resources);
            },
        );

        return self::read($cache->getPath());
    }

    /**
     * @return list<string>
     */
    private function loadVersions(string $cacheDir): array
    {
        $cache = $this->cacheFactory->cache(
            \sprintf('%s/ostrel/openapi.%s.versions.json', $cacheDir, $this->configHash),
            function (ConfigCacheInterface $cache): void {
                [$versions, $resources] = $this->factory->versions();
                $cache->write(json_encode($versions, \JSON_THROW_ON_ERROR), $resources);
            },
        );

        $versions = json_decode(self::read($cache->getPath()), true, flags: \JSON_THROW_ON_ERROR);

        return \is_array($versions) ? array_values(array_filter($versions, \is_string(...))) : [];
    }

    private static function read(string $path): string
    {
        $json = file_get_contents($path);
        if (false === $json) {
            throw new \RuntimeException(\sprintf('Unable to read the OpenAPI document "%s".', $path));
        }

        return $json;
    }
}
