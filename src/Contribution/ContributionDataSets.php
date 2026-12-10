<?php

declare(strict_types=1);

namespace App\Contribution;

use App\Source\ModelContext;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The data sets of the clients that post entities: one for each client and
 * each model in ModelContext. A client can post each model.
 *
 * The clients are in the env variable APP_CONTRIBUTION_CLIENTS. See
 * ContributionClientsConfiguration. A new client is one entry there, and
 * needs no new release. The application makes its data sets.
 *
 * The import does not read these data sets, because they have no feed. The
 * merges read their entities by type, as they read all the data sets.
 */
final readonly class ContributionDataSets
{
    /**
     * @var array<string, ContributionDataSet> by id, sorted
     */
    private array $dataSets;

    /**
     * @param array<array-key, mixed> $config the clients, as app.contribution_clients gives them
     */
    public function __construct(
        #[Autowire(param: 'app.contribution_clients')]
        array $config = [],
    ) {
        /** @var array<string, array{title: string, publisher: string, contact: string|null, licence: string|null}> $clients */
        $clients = new Processor()->processConfiguration(new ContributionClientsConfiguration(), [$config]);

        $dataSets = [];
        foreach ($clients as $client => $entry) {
            foreach (ModelContext::MODELS as $model => $location) {
                $dataSet = new ContributionDataSet((string) $client, $entry['title'], $entry['publisher'], $entry['contact'], $entry['licence'], $model, $location['context']);
                $dataSets[$dataSet->id] = $dataSet;
            }
        }
        ksort($dataSets, \SORT_STRING);
        $this->dataSets = $dataSets;
    }

    /**
     * @return list<ContributionDataSet>
     */
    public function all(): array
    {
        return array_values($this->dataSets);
    }

    /**
     * The data sets of some models, sorted by id.
     *
     * @param list<string> $models
     *
     * @return list<ContributionDataSet>
     */
    public function ofModels(array $models): array
    {
        return array_values(array_filter($this->dataSets, static fn (ContributionDataSet $dataSet): bool => \in_array($dataSet->model, $models, true)));
    }

    public function find(string $id): ?ContributionDataSet
    {
        return $this->dataSets[$id] ?? null;
    }
}
