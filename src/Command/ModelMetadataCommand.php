<?php

declare(strict_types=1);

namespace App\Command;

use App\ModelMetadata\MetadataGenerator;
use App\ModelMetadata\MetadataOverrides;
use App\ModelMetadata\MetadataStore;
use App\ModelMetadata\ModelRepository;
use App\ModelMetadata\ModelUsage;
use App\ModelMetadata\ModelVersion;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Writes the metadata of each version of each data model that a data set
 * uses, to models/{model}/{version}.json.
 *
 * The command finds the models from the context URLs of the data sets. For
 * each model, it reads the tags of the repository, and writes a file for each
 * version that has no file. A file that exists does not change, except with
 * --force. Then the command tells which data sets use an older version than
 * the newest tag.
 *
 * With --check, the command writes nothing. It fails if a data set uses a
 * version without a file, if a file is not the same as the metadata that the
 * command makes now, or if the config app.model_metadata does not fit a file.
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
        #[Option(description: 'Write each file again, also if it exists')]
        bool $force = false,
        #[Option(description: 'Write nothing, and fail if a file is missing or not up to date')]
        bool $check = false,
    ): int {
        return $check ? $this->check($io) : $this->write($io, $force);
    }

    private function write(SymfonyStyle $io, bool $force): int
    {
        $newest = [];
        foreach ($this->models() as $model) {
            $versions = $this->repository->versions($model);
            $newest[$model->model] = $versions[0] ?? null;

            foreach ($versions as $version) {
                $wanted = $model->withVersion($version);
                if ($force || !$this->store->has($wanted->model, $wanted->version)) {
                    $this->store->write($wanted->model, $wanted->version, $this->generate($wanted));
                    $io->writeln(\sprintf('Wrote the metadata of %s %s.', $wanted->model, $wanted->version));
                }
            }
        }

        $unversioned = [];
        $behind = [];
        foreach ($this->usage->dataSets() as $id => ['model' => $model, 'version' => $version]) {
            if (null === $version) {
                $unversioned[$model][] = $id;
            } elseif (null !== ($newest[$model] ?? null) && version_compare($version->version, $newest[$model], '<')) {
                $behind[\sprintf('%s %s. The newest version is %s', $model, $version->version, $newest[$model])][] = $id;
            }
        }

        foreach ($unversioned as $model => $ids) {
            $io->note(\sprintf('%s has no version in its context URL, so it has no metadata. Data sets: %s.', $model, implode(', ', $ids)));
        }
        foreach ($behind as $text => $ids) {
            $io->warning(\sprintf('These data sets use %s: %s.', $text, implode(', ', $ids)));
        }

        $io->success('The metadata is up to date.');

        return Command::SUCCESS;
    }

    private function check(SymfonyStyle $io): int
    {
        $errors = [];
        foreach ($this->usage->versions() as ['version' => $version, 'dataSets' => $dataSets]) {
            $stored = $this->store->read($version->model, $version->version);
            if (null === $stored) {
                $errors[] = \sprintf('%s %s has no metadata file, but %s use it. Run app:model:metadata.', $version->model, $version->version, implode(', ', $dataSets));
            } elseif (MetadataStore::encode($stored) !== MetadataStore::encode($this->generate($version))) {
                $errors[] = \sprintf('The metadata file of %s %s is not up to date. Run app:model:metadata --force.', $version->model, $version->version);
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
     * One version of each model that the data sets use, to find the repository of the model.
     *
     * @return list<ModelVersion>
     */
    private function models(): array
    {
        $models = [];
        foreach ($this->usage->versions() as ['version' => $version]) {
            $models[$version->model] ??= $version;
        }

        return array_values($models);
    }

    /**
     * @return array<string, mixed>
     */
    private function generate(ModelVersion $version): array
    {
        return $this->generator->generate($version, $this->repository->modelYaml($version));
    }
}
