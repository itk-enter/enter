<?php

declare(strict_types=1);

namespace App\Command;

use App\Contribution\ContributionDataSet;
use App\Contribution\ContributionDataSets;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Checks the env variable APP_CONTRIBUTION_CLIENTS and shows the clients.
 *
 * The application reads the variable when a page or a command uses the
 * clients. Run this command after each change, so that an error does not
 * first show on a page.
 */
#[AsCommand(name: 'app:contribution:clients', description: 'Check APP_CONTRIBUTION_CLIENTS and show the clients that post entities')]
final readonly class ContributionClientsCommand
{
    public function __construct(
        #[Autowire(env: 'APP_CONTRIBUTION_CLIENTS')]
        private string $json,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        try {
            $config = json_decode($this->json, true, flags: \JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            $io->error(\sprintf('APP_CONTRIBUTION_CLIENTS is not valid JSON: %s.', $exception->getMessage()));

            return Command::FAILURE;
        }
        if (!\is_array($config)) {
            $io->error('APP_CONTRIBUTION_CLIENTS must be a JSON object, with the id of each client as a key.');

            return Command::FAILURE;
        }

        try {
            $dataSets = new ContributionDataSets($config);
        } catch (InvalidConfigurationException $exception) {
            $io->error(\sprintf('APP_CONTRIBUTION_CLIENTS is not valid: %s', $exception->getMessage()));

            return Command::FAILURE;
        }

        $rows = [];
        foreach ($dataSets->all() as $dataSet) {
            $rows[$dataSet->client] ??= self::row($dataSet);
        }
        if ([] === $rows) {
            $io->success('APP_CONTRIBUTION_CLIENTS is valid. It has no clients.');

            return Command::SUCCESS;
        }

        $io->table(['Id', 'Title', 'Publisher', 'Contact', 'Licence'], array_values($rows));
        $io->success(\sprintf('APP_CONTRIBUTION_CLIENTS is valid. It has %d %s.', \count($rows), 1 === \count($rows) ? 'client' : 'clients'));

        return Command::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private static function row(ContributionDataSet $dataSet): array
    {
        return [$dataSet->client, $dataSet->title, $dataSet->publisher, $dataSet->contact ?? '-', $dataSet->licence ?? '-'];
    }
}
