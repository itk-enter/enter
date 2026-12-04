<?php

declare(strict_types=1);

namespace App\ModelMetadata;

use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientException;

/**
 * Writes and checks the metadata of the data models in ModelContext.
 *
 * build() fetches the version and the description of each model at its ref,
 * makes the metadata with the attributes of enter and the config, and writes
 * one file for each model in the folder of APP_MODELS_VERSION. It removes the
 * file of a model that ModelContext does not have. If a model fails, its old
 * file stays. Then it writes index.json of the version, from the files, and
 * models/index.json, the list of the versions.
 *
 * check() makes the metadata again, and tells each difference from the
 * files. Both need the network. A ref is a tag or a commit, so the fetched
 * files do not change.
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
     * Fetches each model in ModelContext, and writes its metadata file in the
     * folder of the version. It removes the files of the other models.
     *
     * @return list<string> the problems, or an empty list if the metadata of each model is written
     */
    public function build(?LoggerInterface $logger = null): array
    {
        $logger ??= $this->logger;
        $errors = [];
        $locations = $this->locator->locations();

        foreach ($locations as $model => $location) {
            $metadata = $this->metadata($location, $errors);
            if (null !== $metadata && $this->store->write($metadata)) {
                $logger->info('Wrote the metadata of {model} to {version}/{model}.json.', ['model' => $model, 'version' => $this->store->version()]);
            }
        }

        foreach (array_diff($this->store->models(), array_keys($locations)) as $model) {
            $this->store->remove($model);
            $logger->info('Removed {version}/{model}.json, because ModelContext does not have {model}.', ['model' => $model, 'version' => $this->store->version()]);
        }

        if ($this->store->writeIndex()) {
            $logger->info('Wrote the index to {version}/index.json.', ['version' => $this->store->version()]);
        }
        if ($this->store->writeVersions()) {
            $logger->info('Wrote the list of the versions to index.json.');
        }

        return $errors;
    }

    /**
     * Makes the metadata of each model again, and compares it with the files.
     * It writes nothing.
     *
     * @return list<string> the differences, or an empty list if the files fit the code
     */
    public function check(): array
    {
        $errors = [];
        $locations = $this->locator->locations();
        $version = $this->store->version();

        foreach ($locations as $model => $location) {
            $metadata = $this->metadata($location, $errors);
            if (null !== $metadata && $this->store->metadata($model) !== $metadata) {
                $errors[] = \sprintf('The metadata of %s in %s is not up to date. Run bin/console app:model:metadata.', $model, $version);
            }
        }

        foreach (array_diff($this->store->models(), array_keys($locations)) as $model) {
            $errors[] = \sprintf('%s has %s, but ModelContext does not. Run bin/console app:model:metadata.', $version, $model);
        }

        if ($this->store->readIndex() !== $this->store->index()) {
            $errors[] = \sprintf('The index of %s is not up to date. Run bin/console app:model:metadata.', $version);
        }
        if ($this->store->readVersions() !== $this->store->versions()) {
            $errors[] = 'The list of the versions in models/index.json is not up to date. Run bin/console app:model:metadata.';
        }

        return $errors;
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
