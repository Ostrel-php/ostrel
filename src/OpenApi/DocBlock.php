<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\OpenApi;

use PHPStan\PhpDocParser\Ast\PhpDoc\PhpDocNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\PhpDocTagNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\PhpDocTextNode;
use PHPStan\PhpDocParser\Lexer\Lexer;
use PHPStan\PhpDocParser\Parser\ConstExprParser;
use PHPStan\PhpDocParser\Parser\PhpDocParser;
use PHPStan\PhpDocParser\Parser\TokenIterator;
use PHPStan\PhpDocParser\Parser\TypeParser;
use PHPStan\PhpDocParser\ParserConfig;

/**
 * Reads descriptions from PHPDoc comments (ADR 0014).
 *
 * @internal
 */
final class DocBlock
{
    private readonly Lexer $lexer;
    private readonly PhpDocParser $parser;

    public function __construct()
    {
        $config = new ParserConfig([]);
        $constExprParser = new ConstExprParser($config);
        $this->lexer = new Lexer($config);
        $this->parser = new PhpDocParser($config, new TypeParser($config, $constExprParser), $constExprParser);
    }

    /**
     * The first paragraph of the text before the tags, and the following ones.
     *
     * @return array{?string, ?string} The summary and the description
     */
    public function text(string|false $docComment): array
    {
        $node = $this->parse($docComment);
        if (null === $node) {
            return [null, null];
        }

        $lines = [];
        foreach ($node->children as $child) {
            if ($child instanceof PhpDocTagNode) {
                break;
            }
            if ($child instanceof PhpDocTextNode) {
                $lines[] = $child->text;
            }
        }

        $paragraphs = preg_split('/\R\s*\R/', trim(implode("\n", $lines))) ?: [];
        $paragraphs = array_values(array_filter(array_map(static fn (string $paragraph): string => trim(preg_replace('/\s*\R\s*/', ' ', $paragraph) ?? ''), $paragraphs), static fn (string $paragraph): bool => '' !== $paragraph));
        if ([] === $paragraphs) {
            return [null, null];
        }

        $summary = array_shift($paragraphs);

        return [$summary, [] !== $paragraphs ? implode("\n\n", $paragraphs) : null];
    }

    /**
     * The description of a "@param" tag.
     */
    public function parameter(string|false $docComment, string $name): ?string
    {
        foreach ($this->parse($docComment)?->getParamTagValues() ?? [] as $tag) {
            if ('$'.$name === $tag->parameterName) {
                return '' !== trim($tag->description) ? trim($tag->description) : null;
            }
        }

        return null;
    }

    public function isDeprecated(string|false $docComment): bool
    {
        return [] !== ($this->parse($docComment)?->getDeprecatedTagValues() ?? []);
    }

    private function parse(string|false $docComment): ?PhpDocNode
    {
        if (false === $docComment || '' === $docComment) {
            return null;
        }

        return $this->parser->parse(new TokenIterator($this->lexer->tokenize($docComment)));
    }
}
