<?php

declare(strict_types=1);

namespace App\Api;

use App\Contribution\ContributionClients;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * Loads a client of the API by its id, from APP_CONTRIBUTION_CLIENTS.
 *
 * @implements UserProviderInterface<ClientUser>
 */
final readonly class ClientUserProvider implements UserProviderInterface
{
    public function __construct(
        private ContributionClients $clients,
    ) {
    }

    public function loadUserByIdentifier(string $identifier): ClientUser
    {
        $client = $this->clients->find($identifier) ?? throw new UserNotFoundException(\sprintf('No client has the id "%s".', $identifier));

        return new ClientUser($client);
    }

    /**
     * The API is stateless, so the firewall never refreshes a user. The
     * method loads the client again from the config.
     */
    public function refreshUser(UserInterface $user): ClientUser
    {
        if (!$user instanceof ClientUser) {
            throw new UnsupportedUserException(\sprintf('%s is not a client of the API.', $user::class));
        }

        return $this->loadUserByIdentifier($user->getUserIdentifier());
    }

    public function supportsClass(string $class): bool
    {
        return ClientUser::class === $class;
    }
}
