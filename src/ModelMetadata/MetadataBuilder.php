<?php

declare(strict_types=1);

namespace App\ModelMetadata;

use Psr\Log\LoggerInterface;

/**
 * Writes and checks the metadata of the data models that the data sets use.
 *
 * build() fetches the version and the description of each model at its ref,
 * if models/sources/ does not have them yet. This is the only step that needs
 * the network. Then it makes the metadata from the fetched description, the
 * attributes of enter and the config, stores each one as a file, and writes
 * the index "unreleased". It removes the files that no index has.
 *
 * check() makes the metadata again without the network, and tells each
 * difference from the stored files and the index. A test calls it, so CI
 * fails if a developer did not run the command after a change.
 */
final readonly class MetadataBuilder
{
    public function __construct(
        private ModelUsage $usage,
        private ModelRepository $repository,
        private MetadataGenerator $generator,
        private MetadataOverrides $overrides,
        private MetadataStore $store,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @return list<string> the problems, or an empty list if the metadata of each model is written
     */
    public function build(?LoggerInterface $logger = null): array
    {
        $logger ??= $this->logger;
        $errors = $this->usage->problems();
        $old = $this->store->index(MetadataStore::UNRELEASED);
        $index = [];

        foreach ($this->usage->locations() as $model => $location) {
            if (null === $this->store->source($location)) {
                $this->store->writeSource($location, [
                    'version' => $this->repository->version($location),
                    'model' => $this->repository->modelYaml($location),
                ]);
                $logger->info('Fetched {model} at {ref}.', ['model' => $model, 'ref' => $location->ref]);
            }

            $metadata = $this->metadata($location, $errors);
            if (null === $metadata) {
                continue;
            }

            $index[$model] = $this->store->publish($metadata);
            if ($index[$model] !== ($old[$model] ?? null)) {
                $logger->info('The metadata of {model} is in {file}.', ['model' => $model, 'file' => $index[$model]]);
            }
        }

        $this->store->writeIndex(MetadataStore::UNRELEASED, $index);
        foreach ($this->store->prune() as $file) {
            $logger->info('Removed {file}, because no index has it.', ['file' => $file]);
        }

        return $errors;
    }

    /**
     * @return list<string> the differences, or an empty list if the stored metadata fits the code
     */
    public function check(): array
    {
        $errors = $this->usage->problems();
        $locations = $this->usage->locations();
        $index = $this->store->index(MetadataStore::UNRELEASED);

        foreach ($locations as $model => $location) {
            if (null === $this->store->source($location)) {
                $errors[] = \sprintf('%s at %s is not fetched. Run bin/console app:model:metadata.', $model, $location->ref);
                continue;
            }

            $metadata = $this->metadata($location, $errors);
            if (null === $metadata) {
                continue;
            }

            $file = $index[$model] ?? null;
            if (null === $file || 1 !== preg_match(MetadataStore::FILE, $file, $matches) || $matches[1] !== $model || $matches[2] !== MetadataStore::hashOf($metadata) || $this->store->file($file) !== $metadata) {
                $errors[] = \sprintf('The metadata of %s is not up to date. Run bin/console app:model:metadata.', $model);
            }
        }

        foreach (array_diff_key($index, $locations) as $model => $file) {
            $errors[] = \sprintf('The index has %s, but no data set uses it. Run bin/console app:model:metadata.', $model);
        }

        return $errors;
    }

    /**
     * Makes the metadata of a model from its fetched description, with the changes of the config.
     *
     * @param list<string> $errors the errors, to add the errors of the config to
     *
     * @return array<string, mixed>|null the metadata, or null if the config does not fit the model
     */
    private function metadata(ModelLocation $location, array &$errors): ?array
    {
        /** @var array{version: string, model: array<string, mixed>} $source */
        $source = $this->store->source($location);
        $metadata = $this->generator->generate($location, $source['version'], $source['model']);

        $violations = $this->overrides->violations($metadata);
        if ([] !== $violations) {
            array_push($errors, ...$violations);

            return null;
        }

        return $this->overrides->apply($metadata);
    }
}
