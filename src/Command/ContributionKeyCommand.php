<?php

declare(strict_types=1);

namespace App\Command;

use App\Contribution\ContributionClient;
use App\Contribution\ContributionClients;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Makes a new API key for a client, and its hash for the config.
 *
 * The command shows the key one time. Give the key to the client. The command
 * also shows the env variable APP_CONTRIBUTION_CLIENTS with the new hash in
 * "key_hash" of the client. Copy it to .env.local. The old key stops working
 * when the hash changes.
 */
#[AsCommand(name: 'app:contribution:key', description: 'Make a new API key for a client that posts entities')]
final readonly class ContributionKeyCommand
{
    /**
     * The number of random bytes in a key.
     */
    private const int BYTES = 32;

    /**
     * @param string $json the JSON of APP_CONTRIBUTION_CLIENTS, as the env variable has it
     */
    public function __construct(
        private ContributionClients $clients,
        #[Autowire(env: 'APP_CONTRIBUTION_CLIENTS')]
        private string $json,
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
        $hash = ContributionClient::hash($key);
        $io->definitionList(
            ['Key' => $key],
            ['Hash' => $hash],
        );
        $io->note('Give the key to the client. The command does not show it again.');
        $io->text('Set this in .env.local. It has all the clients, with the new hash of "'.$client.'":');
        $io->newLine();
        $io->writeln($this->variable($client, $hash), OutputInterface::OUTPUT_RAW);
        $io->newLine();

        return Command::SUCCESS;
    }

    /**
     * The line of APP_CONTRIBUTION_CLIENTS for .env.local, with a new hash for
     * one client. The other values stay as they are.
     *
     * The value is in single quotes, so Dotenv changes nothing in it. A single
     * quote in the JSON becomes \u0027, because a value in single quotes
     * cannot have one.
     */
    private function variable(string $client, string $hash): string
    {
        /** @var array<string, array<string, mixed>> $config */
        $config = json_decode($this->json, true, flags: \JSON_THROW_ON_ERROR);
        $config[$client]['key_hash'] = $hash;

        return \sprintf("APP_CONTRIBUTION_CLIENTS='%s'", json_encode($config, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_HEX_APOS | \JSON_THROW_ON_ERROR));
    }
}
