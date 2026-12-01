<?php

declare(strict_types=1);

namespace App\Command;

use App\ModelMetadata\MetadataGenerator;
use App\ModelMetadata\MetadataOverrides;
use App\ModelMetadata\MetadataStore;
use App\ModelMetadata\ModelLocation;
use App\ModelMetadata\ModelRepository;
use App\ModelMetadata\ModelUsage;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Writes the metadata of each version of each data model that a data set
 * uses, to models/{model}/{version}.json.
 *
 * The parameter app.model_locations gives the folder of each model on GitHub.
 * The context URL of each data set gives the ref, a tag or a commit. For each
 * folder and ref, the command reads the version from schema.json and the
 * attributes from model.yaml. It writes a file if the version has no file. A
 * file that exists does not change, except with --force.
 *
 * A repository can change a schema and keep its version, for example to
 * change the descriptions. Then two refs give one version, and only one ref
 * can have the file. If a data set moves to the other ref, a test fails,
 * because no file comes from that ref. Use --force only after you compare
 * the two schemas. --force writes the file again from the new ref, so a
 * recipient gets other metadata for a version that it already read.
 *
 * The command fails if a data set has a model without a location, or a
 * context URL that is not a tag or a commit, for example a branch.
 *
 * With --check, the command writes nothing. It fails if a data set uses a
 * folder and ref without a file, if a file is not the same as the metadata
 * that the command makes now, or if the config app.model_metadata does not
 * fit a file.
 */
#[AsCommand(
    name: 'app:model:metadata',
    description: 'Write the metadata of each version of the data models that the data sets use',
)]
final readonly class ModelMetadataCommand
{
    public function __construct(
        private ModelUsage $usage,
        private ModelRepository $repository,
        private MetadataGenerator $generator,
        private MetadataStore $store,
        private MetadataOverrides $overrides,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Write each file again, also if it exists. The metadata of a published version can change')]
        bool $force = false,
        #[Option(description: 'Write nothing, and fail if a file is missing or not up to date')]
        bool $check = false,
    ): int {
        return $check ? $this->check($io) : $this->write($io, $force);
    }

    private function write(SymfonyStyle $io, bool $force): int
    {
        $problems = $this->problems();

        foreach ($this->usage->locations() as ['location' => $location]) {
            $version = $this->repository->version($location);
            if ($force || !$this->store->has($location->model, $version)) {
                $this->store->write($location->model, $version, $this->generate($location, $version));
                $io->writeln(\sprintf('Wrote the metadata of %s %s, from %s.', $location->model, $version, $location->ref));
            }
        }

        if ([] !== $problems) {
            $io->error($problems);

            return Command::FAILURE;
        }

        $io->success('The metadata is up to date.');

        return Command::SUCCESS;
    }

    private function check(SymfonyStyle $io): int
    {
        $errors = $this->problems();
        foreach ($this->usage->locations() as ['location' => $location, 'dataSets' => $dataSets]) {
            $version = $this->store->versionAt($location);
            if (null === $version) {
                $errors[] = \sprintf('%s at %s has no metadata file, but %s use it. Run app:model:metadata.', $location->model, $location->ref, implode(', ', $dataSets));
            } elseif (MetadataStore::encode((array) $this->store->read($location->model, $version)) !== MetadataStore::encode($this->generate($location, $this->repository->version($location)))) {
                $errors[] = \sprintf('The metadata file of %s %s is not up to date. Run app:model:metadata --force.', $location->model, $version);
            }
        }

        foreach ($this->store->all() as $model => $versions) {
            foreach ($versions as $version) {
                $errors = [...$errors, ...$this->overrides->violations((array) $this->store->read($model, $version))];
            }
        }

        if ([] !== $errors) {
            $io->error($errors);

            return Command::FAILURE;
        }

        $io->success('The metadata files are up to date.');

        return Command::SUCCESS;
    }

    /**
     * Gets the data sets that the command cannot find the folder of the model for, grouped by the reason.
     *
     * @return list<string>
     */
    private function problems(): array
    {
        $problems = [];
        foreach ($this->usage->dataSets() as $id => ['problem' => $problem]) {
            if (null !== $problem) {
                $problems[$problem][] = $id;
            }
        }

        return array_map(static fn (string $problem, array $ids): string => \sprintf('%s Data sets: %s.', $problem, implode(', ', $ids)), array_keys($problems), array_values($problems));
    }

    /**
     * @return array<string, mixed>
     */
    private function generate(ModelLocation $location, string $version): array
    {
        return $this->generator->generate($location, $version, $this->repository->modelYaml($location));
    }
}
