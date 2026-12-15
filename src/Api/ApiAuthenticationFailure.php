<?php

declare(strict_types=1);

namespace App\Api;

use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Http\Authentication\AuthenticationFailureHandlerInterface;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/**
 * Answers a request to the API without a valid key.
 *
 * - No key: 401.
 * - A key that no client has: 401. The limit "contribution_failed_key" counts
 *   it for the IP address.
 * - Too many failed keys from the IP address: 429, with Retry-After.
 */
final readonly class ApiAuthenticationFailure implements AuthenticationFailureHandlerInterface, AuthenticationEntryPointInterface
{
    public function __construct(
        #[Target('contribution_failed_key')]
        private RateLimiterFactoryInterface $failedKeys,
    ) {
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return ApiProblem::response(Response::HTTP_UNAUTHORIZED, 'The request has no API key. Give it as "Authorization: Bearer <key>".', headers: ['WWW-Authenticate' => 'Bearer']);
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        $limiter = $this->failedKeys->create((string) $request->getClientIp());
        if ($exception instanceof TooManyLoginAttemptsAuthenticationException) {
            $retryAfter = $limiter->consume(0)->getRetryAfter();

            return ApiProblem::response(Response::HTTP_TOO_MANY_REQUESTS, 'Too many requests with a key that is not valid. Try again later.', headers: ['Retry-After' => (string) max(1, $retryAfter->getTimestamp() - time())]);
        }

        $limiter->consume();

        return ApiProblem::response(Response::HTTP_UNAUTHORIZED, 'The API key is not valid.', headers: ['WWW-Authenticate' => 'Bearer error="invalid_token"']);
    }
}
