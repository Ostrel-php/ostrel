<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests;

use Ostrel\OstrelBundle;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * The Flex recipe stays in line with the bundle (ADR 0015).
 */
final class RecipeTest extends TestCase
{
    private const string RECIPE = __DIR__.'/../recipe/ostrel-php/ostrel/0.1';

    public function testManifestRegistersTheBundleAndCopiesTheConfiguration(): void
    {
        self::assertSame([
            'bundles' => [OstrelBundle::class => ['all']],
            'copy-from-recipe' => ['config/' => '%CONFIG_DIR%/'],
        ], json_decode((string) file_get_contents(self::RECIPE.'/manifest.json'), true, flags: \JSON_THROW_ON_ERROR));
    }

    public function testConfigurationIsValidAndEnablesEveryFeature(): void
    {
        $config = self::process(self::yaml((string) file_get_contents(self::RECIPE.'/config/packages/ostrel.yaml')));

        self::assertSame(self::process([]), $config);
    }

    public function testCommentedValuesAreTheDefaults(): void
    {
        // Uncomments every commented option, keeping the comments
        $uncommented = preg_replace('/^(\s*)# (\s*[a-z_]+:.*)$/m', '$1$2', (string) file_get_contents(self::RECIPE.'/config/packages/ostrel.yaml'));
        self::assertIsString($uncommented);
        $values = self::yaml($uncommented);

        self::assertSame(self::process([]), self::process($values));
        self::assertSame(['view', 'errors', 'openapi', 'pagination', 'sorting', 'versioning'], array_keys($values), 'Every option must be listed.');
    }

    public function testRoutesImportTheDtoRoutes(): void
    {
        self::assertSame(['ostrel_dto_routes' => ['resource' => 'ostrel.dto_routes']], Yaml::parseFile(self::RECIPE.'/config/routes/ostrel.yaml'));
    }

    /**
     * @return array<string, mixed>
     */
    private static function yaml(string $content): array
    {
        $parsed = Yaml::parse($content);
        self::assertIsArray($parsed);
        self::assertIsArray($parsed['ostrel'] ?? null);
        /** @var array<string, mixed> $config */
        $config = $parsed['ostrel'];

        return $config;
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return array<string, mixed>
     */
    private static function process(array $config): array
    {
        $extension = new OstrelBundle()->getContainerExtension();
        self::assertInstanceOf(ConfigurationExtensionInterface::class, $extension);
        $configuration = $extension->getConfiguration([], new ContainerBuilder());
        self::assertInstanceOf(ConfigurationInterface::class, $configuration);

        /** @var array<string, mixed> $processed */
        $processed = self::sorted(new Processor()->processConfiguration($configuration, [$config]));

        return $processed;
    }

    /**
     * Sorts maps by key, so that the order of the options does not matter.
     *
     * @param array<array-key, mixed> $value
     *
     * @return array<array-key, mixed>
     */
    private static function sorted(array $value): array
    {
        if (!array_is_list($value)) {
            ksort($value);
        }

        return array_map(static fn (mixed $item): mixed => \is_array($item) ? self::sorted($item) : $item, $value);
    }
}
