<?php

declare(strict_types=1);

namespace App\ModelMetadata;

use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientException;

/**
 * Makes, writes and checks the metadata of the data models in ModelContext.
 *
 * make() fetches the version and the description of each model at its ref,
 * and makes the metadata with the attributes of enter and the config.
 * target() compares the metadata with the newest version, and gives the
 * version to write: the next version, or the newest version again with
 * $replace. write() writes the files, the index of the version and the list
 * of the versions.
 *
 * check() makes the metadata again, and tells each difference from the
 * newest version. All need the network. A ref is a tag or a commit, so the
 * fetched files do not change.
 */
final readonly class MetadataBuilder
{
    /**
     * Makes the builder with the services that find, fetch, make and store the
     * metadata.
     */
    public function __construct(
        private ModelLocator $locator,
        private ModelRepository $repository,
        private MetadataGenerator $generator,
        private MetadataOverrides $overrides,
        private MetadataStore $store,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Fetches each model in ModelContext and makes its metadata.
     *
     * @return array{errors: list<string>, metadata: array<string, array<string, mixed>>} the problems, and the
     *                                                                                    metadata of each model that
     *                                                                                    has no problem
     */
    public function make(): array
    {
        $errors = [];
        $metadata = [];
        foreach ($this->locator->locations() as $model => $location) {
            $made = $this->metadata($location, $errors);
            if (null !== $made) {
                $metadata[$model] = $made;
            }
        }

        return ['errors' => $errors, 'metadata' => $metadata];
    }

    /**
     * Gives the version to write the metadata to.
     *
     * @param array<string, array<string, mixed>> $metadata the metadata of each model, from make()
     * @param bool                                $replace  true to write the newest version again, for a version that
     *                                                      is not on the base branch
     *
     * @return string|null the version, or null if the newest version has the same metadata
     */
    public function target(array $metadata, bool $replace = false): ?string
    {
        $latest = $this->store->latest();
        if (null !== $latest && [] === $this->differences($metadata, $latest)) {
            return null;
        }

        return $replace && null !== $latest ? $latest : $this->store->next();
    }

    /**
     * Writes the metadata of each model to a version, and removes the files
     * of the other models from it. Then it writes the index of the version
     * and the list of the versions.
     *
     * @param array<string, array<string, mixed>> $metadata the metadata of each model, from make()
     */
    public function write(array $metadata, string $version, ?LoggerInterface $logger = null): void
    {
        $logger ??= $this->logger;
        foreach ($metadata as $model => $data) {
            if ($this->store->write($version, $data)) {
                $logger->info('Wrote the metadata of {model} to {version}/{model}.json.', ['model' => $model, 'version' => $version]);
            }
        }

        foreach (array_diff($this->store->models($version), array_keys($metadata)) as $model) {
            $this->store->remove($version, $model);
            $logger->info('Removed {version}/{model}.json, because ModelContext does not have {model}.', ['model' => $model, 'version' => $version]);
        }

        $this->store->writeIndex($version);
        $this->store->writeListing();
    }

    /**
     * Makes the metadata of each model again, and compares it with the newest
     * version. It writes nothing.
     *
     * @return list<string> the differences, or an empty list if the files fit the code
     */
    public function check(): array
    {
        ['errors' => $errors, 'metadata' => $metadata] = $this->make();
        $latest = $this->store->latest();
        if (null === $latest) {
            return [...$errors, 'models/ has no version. Run bin/console app:model:metadata.'];
        }

        $errors = [...$errors, ...$this->differences($metadata, $latest)];
        if ($this->store->readIndex($latest) !== $this->store->index($latest)) {
            $errors[] = \sprintf('The index of %s is not up to date. Run bin/console app:model:metadata.', $latest);
        }
        if ($this->store->readListing() !== $this->store->listing()) {
            $errors[] = 'The list of the versions in models/index.json is not up to date. Run bin/console app:model:metadata.';
        }

        return $errors;
    }

    /**
     * Compares the metadata with the files of a version.
     *
     * @param array<string, array<string, mixed>> $metadata the metadata of each model
     *
     * @return list<string> the differences
     */
    private function differences(array $metadata, string $version): array
    {
        $differences = [];
        foreach ($metadata as $model => $data) {
            if ($this->store->metadata($model, $version) !== $data) {
                $differences[] = \sprintf('The metadata of %s is not the same as in %s. Run bin/console app:model:metadata.', $model, $version);
            }
        }
        foreach (array_diff($this->store->models($version), array_keys($this->locator->locations())) as $model) {
            $differences[] = \sprintf('%s has %s, but ModelContext does not. Run bin/console app:model:metadata.', $version, $model);
        }

        return $differences;
    }

    /**
     * Fetches a model and makes its metadata, with its type and the changes
     * of the config.
     *
     * @param list<string> $errors the errors, to add the errors of the fetch and of the config to
     *
     * @return array<string, mixed>|null the metadata, or null if the fetch failed or the config does not fit the model
     */
    private function metadata(ModelLocation $location, array &$errors): ?array
    {
        try {
            $type = $this->repository->type($location);
            $metadata = $this->generator->generate($location, $this->repository->version($location), $this->repository->modelYaml($location));
        } catch (\UnexpectedValueException|HttpClientException $exception) {
            $errors[] = \sprintf('Could not read %s at %s: %s', $location->model, $location->ref, $exception->getMessage());

            return null;
        }

        $violations = $this->overrides->violations($metadata);
        if ([] !== $violations) {
            array_push($errors, ...$violations);

            return null;
        }

        return ['model' => $location->model, 'type' => $type, ...$this->overrides->apply($metadata)];
    }
}
