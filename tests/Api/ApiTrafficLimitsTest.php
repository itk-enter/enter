<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Api\ApiProblem;
use App\Api\ApiTrafficLimits;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * Tests the limits for one client and for all the clients, with small limits.
 */
class ApiTrafficLimitsTest extends TestCase
{
    public function testAClientCanSendRequestsUntilItsLimit(): void
    {
        $limits = self::limits(clientMinute: 2);

        $this->assertNull($limits->onAuthenticationSuccess(new Request(), self::token('park-app')));
        $this->assertNull($limits->onAuthenticationSuccess(new Request(), self::token('park-app')));
        $response = $limits->onAuthenticationSuccess(new Request(), self::token('park-app'));

        $this->assertNotNull($response);
        $this->assertSame(429, $response->getStatusCode());
        $this->assertSame(ApiProblem::CONTENT_TYPE, $response->headers->get('Content-Type'));
        $this->assertGreaterThan(0, (int) $response->headers->get('Retry-After'));

        // The limit is for each client.
        $this->assertNull($limits->onAuthenticationSuccess(new Request(), self::token('tour-guide')));
    }

    public function testTheLimitOfADayCountsToo(): void
    {
        $limits = self::limits(clientDay: 1);

        $this->assertNull($limits->onAuthenticationSuccess(new Request(), self::token('park-app')));
        $this->assertSame(429, $limits->onAuthenticationSuccess(new Request(), self::token('park-app'))?->getStatusCode());
    }

    public function testTheLimitForAllTheClientsCountsTheRequestsOfEachClient(): void
    {
        $limits = self::limits(all: 2);

        $this->assertNull($limits->onAuthenticationSuccess(new Request(), self::token('park-app')));
        $this->assertNull($limits->onAuthenticationSuccess(new Request(), self::token('tour-guide')));
        $this->assertSame(429, $limits->onAuthenticationSuccess(new Request(), self::token('museum'))?->getStatusCode());
    }

    private static function limits(int $clientMinute = 100, int $clientDay = 100, int $all = 100): ApiTrafficLimits
    {
        return new ApiTrafficLimits(
            self::factory('minute', $clientMinute),
            self::factory('day', $clientDay),
            self::factory('all', $all),
        );
    }

    private static function factory(string $id, int $limit): RateLimiterFactory
    {
        return new RateLimiterFactory(['id' => $id, 'policy' => 'fixed_window', 'limit' => $limit, 'interval' => '1 minute'], new InMemoryStorage());
    }

    private static function token(string $client): TokenInterface
    {
        return new UsernamePasswordToken(new InMemoryUser($client, null), 'api');
    }
}
