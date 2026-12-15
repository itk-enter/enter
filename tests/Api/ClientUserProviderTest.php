<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Api\ClientUser;
use App\Api\ClientUserProvider;
use App\Contribution\ContributionClients;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * Tests the provider that loads a client of the API as a user.
 */
class ClientUserProviderTest extends TestCase
{
    public function testItLoadsAClientByItsId(): void
    {
        $user = self::provider()->loadUserByIdentifier('park-app');

        $this->assertSame('park-app', $user->getUserIdentifier());
        $this->assertSame([ClientUser::ROLE], $user->getRoles());
        $this->assertSame('Park app', $user->client->title);
    }

    public function testItRefusesAnIdThatNoClientHas(): void
    {
        $this->expectException(UserNotFoundException::class);

        self::provider()->loadUserByIdentifier('kiosk-app');
    }

    public function testItRefreshesOnlyAClient(): void
    {
        $provider = self::provider();

        $this->assertSame('park-app', $provider->refreshUser($provider->loadUserByIdentifier('park-app'))->getUserIdentifier());
        $this->assertTrue($provider->supportsClass(ClientUser::class));
        $this->assertFalse($provider->supportsClass(InMemoryUser::class));

        $this->expectException(UnsupportedUserException::class);
        $provider->refreshUser(new InMemoryUser('park-app', null));
    }

    private static function provider(): ClientUserProvider
    {
        return new ClientUserProvider(new ContributionClients(['park-app' => ['title' => 'Park app', 'publisher' => 'Some municipality']]));
    }
}
