<?php

/*
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Ostrel\Security;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authentication\AuthenticationFailureHandlerInterface;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/**
 * Answers missing or invalid credentials with a 401 problem (ADR 0024).
 *
 * Symfony Security builds these responses itself, in plain text: set this
 * service as the entry point of the firewall and as the failure handler of
 * its authenticator. The exception thrown goes through the error handling
 * of Ostrel, like any other.
 */
final readonly class UnauthorizedHandler implements AuthenticationEntryPointInterface, AuthenticationFailureHandlerInterface
{
    /**
     * @param string $challenge The WWW-Authenticate header, such as "Bearer" or 'Basic realm="API"'
     */
    public function __construct(
        private string $challenge = 'Bearer',
    ) {
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        throw new UnauthorizedException($this->challenge, 'Authentication is required to access this resource.');
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        // Not the previous exception: Symfony Security would find it and start the authentication again
        throw new UnauthorizedException($this->challenge, strtr($exception->getMessageKey(), $exception->getMessageData()));
    }
}
