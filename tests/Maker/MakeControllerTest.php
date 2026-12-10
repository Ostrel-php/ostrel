<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Tests\Maker;

use Symfony\Bundle\MakerBundle\Exception\RuntimeCommandException;
use Symfony\Component\Console\Exception\InvalidArgumentException;

final class MakeControllerTest extends MakerTestCase
{
    public function testController(): void
    {
        $this->make('ostrel:make:controller', ['name' => 'Book']);

        $this->assertGenerated('src/Controller/BookController.php', <<<'PHP'
            <?php

            declare(strict_types=1);

            namespace App\Controller;

            use Ostrel\Attribute\Get;
            use Symfony\Component\Routing\Attribute\Route;

            #[Route('/book')]
            final class BookController
            {
                /**
                 * @return array{message: string}
                 */
                #[Get('')]
                public function index(): array
                {
                    return ['message' => 'Edit src/Controller/BookController.php'];
                }
            }

            PHP);

        $response = $this->request('GET', '/book');
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('{"message":"Edit src/Controller/BookController.php"}', $response->getContent());
        $this->assertStaticAnalysisPasses();
    }

    public function testInvokableControllerInASubdirectory(): void
    {
        $this->make('ostrel:make:controller', ['name' => 'Admin\BookReview', '--invokable' => true]);

        $this->assertGenerated('src/Controller/Admin/BookReviewController.php', <<<'PHP'
            <?php

            declare(strict_types=1);

            namespace App\Controller\Admin;

            use Ostrel\Attribute\Get;

            #[Get('/admin/book-review')]
            final class BookReviewController
            {
                /**
                 * @return array{message: string}
                 */
                public function __invoke(): array
                {
                    return ['message' => 'Edit src/Controller/Admin/BookReviewController.php'];
                }
            }

            PHP);

        self::assertSame(200, $this->request('GET', '/admin/book-review')->getStatusCode());
        $this->assertStaticAnalysisPasses();
    }

    public function testNameIsAsked(): void
    {
        $this->make('ostrel:make:controller', answers: ['Book']);

        self::assertFileExists($this->directory.'/src/Controller/BookController.php');
    }

    public function testExistingFileIsNotOverwritten(): void
    {
        $file = $this->directory.'/src/Controller/BookController.php';
        $existing = '<?php namespace '.$this->namespace.'\Controller; final class BookController {}';
        file_put_contents($file, $existing);

        try {
            $this->make('ostrel:make:controller', ['name' => 'Book']);
            self::fail('The existing controller must be kept.');
        } catch (RuntimeCommandException $e) {
            self::assertStringContainsString('already exists', $e->getMessage());
        }

        self::assertStringEqualsFile($file, $existing);
    }

    public function testNameIsRequired(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The name of the controller is missing.');

        $this->make('ostrel:make:controller');
    }
}
