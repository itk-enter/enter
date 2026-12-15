<?php

declare(strict_types=1);

namespace App\Api;

use App\Contribution\ContributionClients;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

/**
 * Finds the client of the API key in "Authorization: Bearer <key>".
 *
 * An IP address with too many failed keys gets no more tries until the limit
 * "contribution_failed_key" lets it try again, also with a valid key. Thus
 * nobody can guess keys. ApiAuthenticationFailure counts the failed keys.
 */
final readonly class ApiKeyHandler implements AccessTokenHandlerInterface
{
    public function __construct(
        private ContributionClients $clients,
        private RequestStack $requests,
        #[Target('contribution_failed_key')]
        private RateLimiterFactoryInterface $failedKeys,
    ) {
    }

    public function getUserBadgeFrom(#[\SensitiveParameter] string $accessToken): UserBadge
    {
        $ip = (string) $this->requests->getCurrentRequest()?->getClientIp();
        if (0 === $this->failedKeys->create($ip)->consume(0)->getRemainingTokens()) {
            throw new TooManyLoginAttemptsAuthenticationException();
        }

        $client = $this->clients->findByKey($accessToken) ?? throw new BadCredentialsException('No client has the key.');

        return new UserBadge($client->id);
    }
}
