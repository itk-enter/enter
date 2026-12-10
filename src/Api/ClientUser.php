<?php

declare(strict_types=1);

namespace App\Api;

use App\Contribution\ContributionClient;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * The client that sent a request to the API, as the user of the security
 * component. The key of the request selects the client.
 */
final readonly class ClientUser implements UserInterface
{
    /**
     * The role of each client. The API requires it.
     */
    public const string ROLE = 'ROLE_CONTRIBUTION_CLIENT';

    public function __construct(
        public ContributionClient $client,
    ) {
    }

    public function getRoles(): array
    {
        return [self::ROLE];
    }

    public function getUserIdentifier(): string
    {
        return $this->client->id;
    }
}
