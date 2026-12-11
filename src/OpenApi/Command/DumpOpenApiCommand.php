<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\OpenApi\Command;

use Ostrel\OpenApi\OpenApiDocument;
use Ostrel\View\EventListener\ViewListener;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Yaml\Yaml;

/**
 * Writes the OpenAPI document, for CI, exports and client generation (ADR 0014).
 *
 * @internal
 */
#[AsCommand(name: 'ostrel:openapi:dump', description: 'Dumps the OpenAPI document of the API')]
final class DumpOpenApiCommand extends Command
{
    public function __construct(
        private readonly OpenApiDocument $document,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('format', null, InputOption::VALUE_REQUIRED, 'Output format: "json", or "yaml" when symfony/yaml is installed', 'json')
            ->addOption('output', 'o', InputOption::VALUE_REQUIRED, 'File to write, the standard output when omitted')
            ->addOption('api-version', null, InputOption::VALUE_REQUIRED, 'API version whose document is written, see #[ApiVersion]; the routes without version when omitted');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $format = $input->getOption('format');

        if ('yaml' === $format && !class_exists(Yaml::class)) {
            $io->error('The YAML format requires symfony/yaml: run "composer require symfony/yaml".');

            return Command::FAILURE;
        }
        if (!\in_array($format, ['json', 'yaml'], true)) {
            $io->error(\sprintf('Unsupported format "%s": use "json" or "yaml".', \is_string($format) ? $format : get_debug_type($format)));

            return Command::INVALID;
        }

        $version = $input->getOption('api-version');
        $versions = $this->document->versions();
        if (null !== $version && !\in_array($version, $versions, true)) {
            $io->error([] === $versions
                ? 'The API has no version: no route carries #[ApiVersion].'
                : \sprintf('Unknown API version "%s": use one of "%s".', \is_string($version) ? $version : get_debug_type($version), implode('", "', $versions)));

            return Command::INVALID;
        }

        // Objects keep empty maps as maps
        $document = json_decode($this->document->json(\is_string($version) ? $version : null), false, flags: \JSON_THROW_ON_ERROR);
        $content = 'yaml' === $format
            ? Yaml::dump($document, 20, 2, Yaml::DUMP_OBJECT_AS_MAP | Yaml::DUMP_EMPTY_ARRAY_AS_SEQUENCE | Yaml::DUMP_MULTI_LINE_LITERAL_BLOCK)
            : json_encode($document, ViewListener::JSON_ENCODE_OPTIONS | \JSON_PRETTY_PRINT | \JSON_THROW_ON_ERROR)."\n";

        $file = $input->getOption('output');
        if (!\is_string($file)) {
            $output->write($content, false, OutputInterface::OUTPUT_RAW);

            return Command::SUCCESS;
        }

        if (false === file_put_contents($file, $content)) {
            $io->error(\sprintf('Unable to write "%s".', $file));

            return Command::FAILURE;
        }
        $io->success(\sprintf('OpenAPI document written to "%s".', $file));

        return Command::SUCCESS;
    }
}
