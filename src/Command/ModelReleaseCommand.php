<?php

declare(strict_types=1);

namespace App\Command;

use App\ModelMetadata\MetadataRelease;
use Psr\Log\LogLevel;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Logger\ConsoleLogger;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Makes the metadata of the data models part of a release. See MetadataRelease.
 */
#[AsCommand(
    name: 'app:model:release',
    description: 'Write the index of the metadata of a release, and the release to config/packages/release.yaml',
)]
final readonly class ModelReleaseCommand
{
    public function __construct(
        private MetadataRelease $release,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'The release, for example 1.2.0')]
        string $release,
    ): int {
        $errors = $this->release->publish($release, new ConsoleLogger($io, [LogLevel::INFO => OutputInterface::VERBOSITY_NORMAL]));

        if ([] !== $errors) {
            $io->error($errors);

            return Command::FAILURE;
        }

        $io->success(\sprintf('The metadata is part of release %s.', $release));

        return Command::SUCCESS;
    }
}
