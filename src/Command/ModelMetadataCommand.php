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
 * Writes the metadata of each data model in ModelContext to the folder of
 * APP_MODELS_VERSION in models/, or checks it with --check. See MetadataBuilder.
 *
 * Before it writes, the command asks to continue, because a folder that is
 * on develop must not change. Then the version must go up first.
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
    ): int {
        if (!$check && !$io->confirm($this->question(), true)) {
            $io->note('The command wrote nothing.');

            return Command::SUCCESS;
        }

        $errors = $check
            ? $this->builder->check()
            : $this->builder->build(new ConsoleLogger($io, [LogLevel::INFO => OutputInterface::VERBOSITY_NORMAL]));

        if ([] !== $errors) {
            $io->error($errors);

            return Command::FAILURE;
        }

        $io->success($check ? 'The metadata fits the code.' : 'The metadata is up to date.');

        return Command::SUCCESS;
    }

    /**
     * The question before the command writes: it tells the version, and if
     * the command writes a new folder or changes the files of the folder.
     */
    private function question(): string
    {
        $version = $this->store->version();

        return [] === $this->store->models()
            ? \sprintf('The current metadata version is %s. You are about to write the metadata of %1$s. Continue?', $version)
            : \sprintf('The current metadata version is %s. You are about to override the metadata of %1$s. If %1$s is on develop, raise APP_MODELS_VERSION first. Continue?', $version);
    }
}
