<?php

declare(strict_types=1);

namespace App\Command;

use App\ModelMetadata\MetadataBuilder;
use App\ModelMetadata\MetadataStore;
use Psr\Log\LogLevel;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Logger\ConsoleLogger;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Writes the metadata of each data model in ModelContext to models/, or
 * checks it with --check. See MetadataBuilder.
 *
 * If the metadata is the same as in the newest version, the command writes
 * nothing. Otherwise it writes the next version, or the newest version again
 * with --replace. Before it writes, it tells the version and asks to
 * continue.
 */
#[AsCommand(
    name: 'app:model:metadata',
    description: 'Write the metadata of the data models in ModelContext',
)]
final readonly class ModelMetadataCommand
{
    public function __construct(
        private MetadataBuilder $builder,
        private MetadataStore $store,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Write nothing, and fail if the metadata does not fit the code. Needs the network')]
        bool $check = false,
        #[Option(description: 'Write the newest version again, in place of a new version. Only for a version that is not on develop')]
        bool $replace = false,
    ): int {
        if ($check) {
            return $this->result($io, $this->builder->check(), 'The metadata fits the code.');
        }

        ['errors' => $errors, 'metadata' => $metadata] = $this->builder->make();
        if ([] !== $errors) {
            return $this->result($io, $errors, '');
        }

        $latest = $this->store->latest();
        $version = $this->builder->target($metadata, $replace);
        $logger = new ConsoleLogger($io, [LogLevel::INFO => OutputInterface::VERBOSITY_NORMAL]);
        if (null === $version) {
            // The files are the same, so this only writes the index and the list of the versions again.
            $this->builder->write($metadata, (string) $latest, $logger);
            $io->success(\sprintf('No changes. The metadata is the same as in %s.', $latest));

            return Command::SUCCESS;
        }

        $question = $version === $latest
            ? \sprintf('You are about to override the metadata of %s. Continue?', $version)
            : \sprintf('The newest version is %s. You are about to write the metadata of %s. Continue?', $latest ?? 'none', $version);
        if (!$io->confirm($question, true)) {
            $io->note('The command wrote nothing.');

            return Command::SUCCESS;
        }

        $this->builder->write($metadata, $version, $logger);

        return $this->result($io, [], \sprintf('The metadata is in %s.', $version));
    }

    /**
     * Shows the errors, or the success message.
     *
     * @param list<string> $errors
     */
    private function result(SymfonyStyle $io, array $errors, string $success): int
    {
        if ([] !== $errors) {
            $io->error($errors);

            return Command::FAILURE;
        }

        $io->success($success);

        return Command::SUCCESS;
    }
}
