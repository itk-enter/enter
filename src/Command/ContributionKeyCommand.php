<?php

declare(strict_types=1);

namespace App\Command;

use App\Contribution\ContributionClient;
use App\Contribution\ContributionClients;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Makes a new API key for a client, and its hash for the config.
 *
 * The command shows the key one time. Give the key to the client, and put the
 * hash in "key_hash" of the client in the env variable APP_CONTRIBUTION_CLIENTS.
 * The old key stops working when the hash changes.
 */
#[AsCommand(name: 'app:contribution:key', description: 'Make a new API key for a client that posts entities')]
final readonly class ContributionKeyCommand
{
    /**
     * The number of random bytes in a key.
     */
    private const int BYTES = 32;

    public function __construct(
        private ContributionClients $clients,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('The id of the client in APP_CONTRIBUTION_CLIENTS')]
        string $client,
    ): int {
        if (null === $this->clients->find($client)) {
            $io->error(\sprintf('No client has the id "%s". The clients are: %s.', $client, implode(', ', array_map(static fn (ContributionClient $client): string => $client->id, $this->clients->all())) ?: 'none'));

            return Command::FAILURE;
        }

        $key = bin2hex(random_bytes(self::BYTES));
        $io->definitionList(
            ['Key' => $key],
            ['Hash' => ContributionClient::hash($key)],
        );
        $io->note([
            'Give the key to the client. The command does not show it again.',
            \sprintf('Put the hash in "key_hash" of "%s" in APP_CONTRIBUTION_CLIENTS, for example in .env.local.', $client),
        ]);

        return Command::SUCCESS;
    }
}
