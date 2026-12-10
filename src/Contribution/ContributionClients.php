<?php

declare(strict_types=1);

namespace App\Contribution;

use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The clients that post entities, from the JSON of the env variable
 * APP_CONTRIBUTION_CLIENTS. See ContributionClientsConfiguration.
 */
final readonly class ContributionClients
{
    /**
     * @var array<string, ContributionClient> by id, sorted
     */
    private array $clients;

    /**
     * @param array<array-key, mixed> $config the clients, as app.contribution_clients gives them
     */
    public function __construct(
        #[Autowire(param: 'app.contribution_clients')]
        array $config = [],
    ) {
        /** @var array<string, array{title: string, publisher: string, contact: string|null, licence: string|null, key_hash: string|null}> $entries */
        $entries = new Processor()->processConfiguration(new ContributionClientsConfiguration(), [$config]);

        $clients = [];
        foreach ($entries as $id => $entry) {
            $clients[(string) $id] = new ContributionClient((string) $id, $entry['title'], $entry['publisher'], $entry['contact'], $entry['licence'], $entry['key_hash']);
        }
        ksort($clients, \SORT_STRING);
        $this->clients = $clients;
    }

    /**
     * @return list<ContributionClient>
     */
    public function all(): array
    {
        return array_values($this->clients);
    }

    public function find(string $id): ?ContributionClient
    {
        return $this->clients[$id] ?? null;
    }

    /**
     * Finds the client that has a key.
     *
     * @return ContributionClient|null the client, or null if no client has the key
     */
    public function findByKey(string $key): ?ContributionClient
    {
        return array_find($this->clients, static fn (ContributionClient $client): bool => $client->hasKey($key));
    }
}
