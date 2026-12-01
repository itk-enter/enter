<?php

declare(strict_types=1);

namespace App\Command;

use App\ModelMetadata\MetadataBuilder;
use Psr\Log\LogLevel;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Logger\ConsoleLogger;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Writes the metadata of each data model that a data set uses to models/, or
 * checks it with --check. See MetadataBuilder.
 */
#[AsCommand(
    name: 'app:model:metadata',
    description: 'Write the metadata of the data models that the data sets use',
)]
final readonly class ModelMetadataCommand
{
    public function __construct(
        private MetadataBuilder $builder,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Write nothing, and fail if the metadata does not fit the code. Needs no network')]
        bool $check = false,
    ): int {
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
}
