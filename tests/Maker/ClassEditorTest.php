<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Maker;

use Ostrel\Attribute\Post;
use Ostrel\Maker\ClassEditor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Exception\RuntimeException;

final class ClassEditorTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function importProvider(): iterable
    {
        yield 'first import' => ["<?php\nnamespace App;\n\nclass A {}", 'Post', "<?php\nnamespace App;\n\nuse Ostrel\\Attribute\\Post;\n\nclass A {}"];
        yield 'before' => ["<?php\nnamespace App;\n\nuse Z\\Z;\n\nclass A {}", 'Post', "<?php\nnamespace App;\n\nuse Ostrel\\Attribute\\Post;\nuse Z\\Z;\n\nclass A {}"];
        yield 'after' => ["<?php\nnamespace App;\n\nuse B\\B;\n\nclass A { use T; }", 'Post', "<?php\nnamespace App;\n\nuse B\\B;\nuse Ostrel\\Attribute\\Post;\n\nclass A { use T; }"];
        yield 'Windows line endings' => ["<?php\r\nnamespace App;\r\n\r\nclass A {}", 'Post', "<?php\r\nnamespace App;\r\n\r\nuse Ostrel\\Attribute\\Post;\r\n\r\nclass A {}"];

        foreach ([
            'already imported' => ["<?php\nnamespace App;\nuse Ostrel\\Attribute\\Post;\nclass A {}", 'Post'],
            'same namespace' => ["<?php\nnamespace Ostrel\\Attribute;\nclass A {}", 'Post'],
            'short name imported' => ["<?php\nnamespace App;\nuse App\\Entity\\Post;\nclass A {}", '\\'.Post::class],
            'short name used as an alias' => ["<?php\nnamespace App;\nuse App\\Entity\\Article as Post;\nclass A {}", '\\'.Post::class],
            'short name in a group' => ["<?php\nnamespace App;\nuse App\\Entity\\{Article, Post};\nclass A {}", '\\'.Post::class],
            'no namespace' => ["<?php\nclass A {}", '\\'.Post::class],
            'namespace with braces' => ["<?php\nnamespace App {\nclass A {}\n}", '\\'.Post::class],
        ] as $name => [$code, $expected]) {
            yield $name => [$code, $expected, $code];
        }
    }

    #[DataProvider('importProvider')]
    public function testImport(string $code, string $expectedName, string $expectedCode): void
    {
        $editor = new ClassEditor($code);

        self::assertSame($expectedName, $editor->import(Post::class));
        self::assertSame($expectedCode, $editor->code());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function attributeProvider(): iterable
    {
        yield 'modifiers' => ["<?php\nfinal readonly class A {}", "<?php\n#[B]\nfinal readonly class A {}"];
        yield 'existing attribute and comment' => ["<?php\n/** Doc. */\n#[C(D::class)]\nclass A {}", "<?php\n/** Doc. */\n#[C(D::class)]\n#[B]\nclass A {}"];
        yield 'anonymous class before' => ["<?php\n\$a = new class {};\nclass A {}", "<?php\n\$a = new class {};\n#[B]\nclass A {}"];
    }

    #[DataProvider('attributeProvider')]
    public function testAddAttribute(string $code, string $expected): void
    {
        $editor = new ClassEditor($code);
        $editor->addAttribute('#[B]');

        self::assertSame($expected, $editor->code());
    }

    public function testFileWithoutClass(): void
    {
        $this->expectException(RuntimeException::class);

        new ClassEditor('<?php enum A {}')->addAttribute('#[B]');
    }
}
