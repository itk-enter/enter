<?php

declare(strict_types=1);

namespace App\Api;

use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationSuccessHandlerInterface;

/**
 * Applies the traffic limits to each request with a valid key.
 *
 * Each request counts for three limits in config/packages/rate_limiter.yaml:
 *
 * - contribution_client_minute and contribution_client_day: the requests of
 *   one client.
 * - contribution_all: the requests of all the clients together, so that many
 *   clients cannot flood the broker together.
 *
 * If a limit has no more requests, the answer is 429 with Retry-After. Else
 * the request continues.
 */
final readonly class ApiTrafficLimits implements AuthenticationSuccessHandlerInterface
{
    /**
     * The key of the limit for all the clients together.
     */
    private const string ALL = 'all';

    public function __construct(
        #[Target('contribution_client_minute')]
        private RateLimiterFactoryInterface $clientMinute,
        #[Target('contribution_client_day')]
        private RateLimiterFactoryInterface $clientDay,
        #[Target('contribution_all')]
        private RateLimiterFactoryInterface $all,
    ) {
    }

    /**
     * Each call uses one request of each limit.
     *
     * @phpstan-impure
     */
    public function onAuthenticationSuccess(Request $request, TokenInterface $token): ?Response
    {
        $client = $token->getUserIdentifier();
        $limits = [
            $this->clientMinute->create($client)->consume(),
            $this->clientDay->create($client)->consume(),
            $this->all->create(self::ALL)->consume(),
        ];

        $refused = array_filter($limits, static fn ($limit): bool => !$limit->isAccepted());
        if ([] === $refused) {
            return null;
        }

        $retryAfter = max(array_map(static fn ($limit): int => $limit->getRetryAfter()->getTimestamp(), $refused)) - time();

        return ApiProblem::response(Response::HTTP_TOO_MANY_REQUESTS, 'Too many requests. Try again later.', headers: ['Retry-After' => (string) max(1, $retryAfter)]);
    }
}
