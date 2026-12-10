<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace App\Controller;

use Ostrel\Attribute\Get;
use Symfony\Component\HttpFoundation\Response;

/**
 * The only HTML page of the sandbox: the profiler toolbar needs one.
 */
final class HomeController
{
    #[Get('/', name: 'home', format: 'html')]
    public function __invoke(): Response
    {
        return new Response(<<<'HTML'
            <!DOCTYPE html>
            <html lang="en">
                <head>
                    <meta charset="UTF-8">
                    <title>Ostrel sandbox</title>
                </head>
                <body>
                    <h1>Ostrel sandbox</h1>
                    <ul>
                        <li><a href="/numbers?page=2&amp;itemsPerPage=3&amp;sort=-value">Sorted and paginated list</a></li>
                        <li><a href="/numbers?sort=unknown">Problem</a></li>
                        <li><a href="/openapi.json">OpenAPI document</a></li>
                        <li><a href="/_profiler/">Profiler</a> (development only)</li>
                    </ul>
                </body>
            </html>
            HTML);
    }
}
