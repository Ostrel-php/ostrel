<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Routing;

use Ostrel\Attribute\ApiVersion;
use Ostrel\OstrelBundle;
use Ostrel\Routing\ApiVersioning;
use Ostrel\Tests\Fixtures\Versioning\BookV1Controller;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Routing\RouterInterface;

final class ApiVersionTest extends KernelTestCase
{
    public function testRoutesArePrefixedWithTheirVersion(): void
    {
        self::bootKernel(['environment' => 'versioning']);
        $router = self::getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);

        $paths = array_map(static fn ($route): string => $route->getPath(), $router->getRouteCollection()->all());
        ksort($paths);

        self::assertSame([
            'archive_v2026-01' => '/v2026-01/archive',
            'authors_v1' => '/v1/authors',
            'authors_v2' => '/v2/authors',
            'books_legacy_v1' => '/v1/books/legacy',
            'books_show_v1' => '/v1/books/{id}',
            'books_show_v2' => '/v2/books/{id}',
            'genres_v1.en' => '/v1/genres',
            'genres_v1.fr' => '/v1/genres-fr',
            'genres_v2.en' => '/v2/genres',
            'genres_v2.fr' => '/v2/genres-fr',
            'health' => '/health',
            'notes_create_v2' => '/v2/notes',
            'ostrel_openapi' => '/openapi.json',
            'ostrel_openapi_version' => '/v{version}/openapi.json',
        ], $paths);
    }

    public function testUrlsAreGeneratedFromVersionedNamesAndAliases(): void
    {
        self::bootKernel(['environment' => 'versioning']);
        $router = self::getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);

        self::assertSame('/v1/books/1', $router->generate('books_show_v1', ['id' => 1]));
        self::assertSame('/v2/genres-fr', $router->generate('genres_v2', ['_locale' => 'fr']));
        self::assertSame('/v1/genres', $router->generate('kinds_v1', ['_locale' => 'en']));
        self::assertSame('/v2/genres', $router->generate('kinds_v2', ['_locale' => 'en']));
        self::assertSame('/v1/books/1', $router->generate(BookV1Controller::class.'::show', ['id' => 1]));
    }

    public function testDeprecatedAliasStaysDeprecated(): void
    {
        self::bootKernel(['environment' => 'versioning']);
        $router = self::getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);
        $alias = $router->getRouteCollection()->getAlias('book_old_v1');

        self::assertNotNull($alias);
        self::assertSame('books_show_v1', $alias->getId());
        self::assertTrue($alias->isDeprecated());
        self::assertSame(['package' => 'acme/api', 'version' => '1.2', 'message' => 'The "book_old_v1" route alias is deprecated. You should stop using it, as it will be removed in the future.'], $alias->getDeprecation('book_old_v1'));
    }

    public function testVersionWithADashCanBeDeprecated(): void
    {
        self::assertSame('@1780272000', self::request('/v2026-01/archive')->headers->get('Deprecation'));
    }

    public function testEachVersionIsServed(): void
    {
        self::assertSame('{"title":"Dune","version":"1"}', self::request('/v1/books/1')->getContent());
        self::assertSame('{"title":"Dune","version":"2"}', self::request('/v2/books/1')->getContent());
        self::assertSame('legacy', self::request('/v1/books/legacy')->getContent());
        self::assertSame('["Frank Herbert"]', self::request('/v2/authors')->getContent());
        self::assertSame(201, self::request('/v2/notes', 'POST', '{"text":"Spice"}')->getStatusCode());
        self::assertSame(404, self::request('/books/1')->getStatusCode());
        self::assertSame(404, self::request('/v3/books/1')->getStatusCode());
    }

    public function testDeprecatedVersionSendsDeprecationHeaders(): void
    {
        $response = self::request('/v1/books/1');

        self::assertSame('@1796083200', $response->headers->get('Deprecation'));
        self::assertSame('Wed, 30 Jun 2027 00:00:00 GMT', $response->headers->get('Sunset'));
        self::assertSame('<https://example.com/v2>; rel="deprecation"', $response->headers->get('Link'));
    }

    public function testErrorsOfADeprecatedVersionAreDeprecatedToo(): void
    {
        $response = self::request('/v1/books/99');

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('@1796083200', $response->headers->get('Deprecation'));
    }

    public function testOtherVersionsAndRoutesWithoutVersionAreNotDeprecated(): void
    {
        self::assertFalse(self::request('/v2/books/1')->headers->has('Deprecation'));
        self::assertFalse(self::request('/health')->headers->has('Deprecation'));
    }

    public function testPrefixCanBeChanged(): void
    {
        self::assertSame('{"title":"Dune","version":"2"}', self::request('/api/2/books/1', environment: 'versioning_prefix')->getContent());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidConfigurationProvider(): iterable
    {
        yield 'prefix without version' => [['prefix' => '/api'], 'The version prefix must start with "/", hold "{version}" once'];
        yield 'relative prefix' => [['prefix' => 'v{version}'], 'The version prefix must start with "/"'];
        yield 'invalid date' => [['deprecated' => ['1' => ['since' => 'someday']]], 'Invalid date "someday"'];
        yield 'relative date' => [['deprecated' => ['1' => ['since' => 'now']]], 'Invalid date "now"'];
        yield 'relative sunset' => [['deprecated' => ['1' => ['since' => '2026-12-01', 'sunset' => '+1 month']]], 'Invalid date "+1 month"'];
        yield 'impossible date' => [['deprecated' => ['1' => ['since' => '2026-02-31']]], 'Invalid date "2026-02-31"'];
        yield 'missing date' => [['deprecated' => ['1' => ['sunset' => '2027-01-01']]], 'The child config "since" under "ostrel.versioning.deprecated.1" must be configured'];
    }

    /**
     * @param array<string, mixed> $versioning
     */
    #[DataProvider('invalidConfigurationProvider')]
    public function testInvalidConfigurationIsRejected(array $versioning, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage($message);

        $extension = new OstrelBundle()->getContainerExtension();
        self::assertInstanceOf(ConfigurationExtensionInterface::class, $extension);
        $configuration = $extension->getConfiguration([], new ContainerBuilder());
        self::assertNotNull($configuration);
        new Processor()->processConfiguration($configuration, [['versioning' => $versioning]]);
    }

    public function testDateWithATimeIsAccepted(): void
    {
        self::assertSame('2026-12-01T12:00:00+00:00', ApiVersioning::date('2026-12-01T14:00:00+02:00')->setTimezone(new \DateTimeZone('UTC'))->format(\DATE_ATOM));
    }

    public function testInvalidVersionIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The API version "v 2" must only contain letters, digits, ".", "_" or "-".');

        new ApiVersion('1', 'v 2');
    }

    public function testDuplicatedVersionsAreMerged(): void
    {
        self::assertSame(['1', '2'], new ApiVersion('1', '2', '1')->versions);
    }

    public function testDumpOfAVersion(): void
    {
        $tester = new CommandTester(new Application(self::bootKernel(['environment' => 'versioning']))->find('ostrel:openapi:dump'));

        self::assertSame(0, $tester->execute(['--api-version' => '2']));
        self::assertStringContainsString('"/v2/books/{id}"', $tester->getDisplay());
        self::assertSame(2, $tester->execute(['--api-version' => '9']));
        self::assertStringContainsString('Unknown API version "9": use one of "1", "2", "2026-01".', $tester->getDisplay());
    }

    public function testDocumentOfEachVersion(): void
    {
        $unversioned = self::document('/openapi.json');
        $v1 = self::document('/v1/openapi.json');
        $v2 = self::document('/v2/openapi.json');

        self::assertSame(['/health'], array_keys($unversioned['paths']));
        self::assertSame(['/health', '/v1/authors', '/v1/books/{id}', '/v1/genres', '/v1/genres-fr'], array_keys($v1['paths']));
        self::assertSame(['/health', '/v2/authors', '/v2/books/{id}', '/v2/genres', '/v2/genres-fr', '/v2/notes'], array_keys($v2['paths']));
        self::assertTrue($v1['paths']['/v1/books/{id}']['get']['deprecated'] ?? null);
        self::assertArrayNotHasKey('deprecated', $v1['paths']['/health']['get']);
        self::assertArrayNotHasKey('deprecated', $v2['paths']['/v2/books/{id}']['get']);
        self::assertSame(404, self::request('/v9/openapi.json')->getStatusCode());
    }

    /**
     * @return array{paths: array<string, array<string, array<string, mixed>>>}
     */
    private static function document(string $path): array
    {
        $response = self::request($path);
        self::assertSame(200, $response->getStatusCode());

        /** @var array{paths: array<string, array<string, array<string, mixed>>>} $document */
        $document = json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR);

        return $document;
    }

    private static function request(string $uri, string $method = 'GET', string $content = '', string $environment = 'versioning'): Response
    {
        $kernel = self::bootKernel(['environment' => $environment, 'debug' => false]);
        $request = Request::create($uri, $method, server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], content: $content);

        return $kernel->handle($request, HttpKernelInterface::MAIN_REQUEST);
    }
}
