<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

use Ostrel\Tests\Fixtures\MakerKernel;
use Symfony\Component\HttpFoundation\Request;

// Handles a request in the temporary application of a maker test: a new process sees the classes as just written
/** @var list<string> $arguments */
$arguments = $_SERVER['argv'];
[, $directory, $namespace, $method, $uri] = $arguments;

require $directory.'/autoload.php';

$request = Request::create($uri, $method, server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], content: (string) stream_get_contents(\STDIN));
$response = (new MakerKernel('run', $directory, $namespace))->handle($request);

echo json_encode([$response->getStatusCode(), $response->getContent()], \JSON_THROW_ON_ERROR);
