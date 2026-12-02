<?php

declare(strict_types=1);

namespace App\ModelMetadata;

use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientException;

/**
 * Writes and checks the metadata of the data models that the data sets use.
 *
 * build() fetches the version and the description of each model at its ref,
 * makes the metadata with the attributes of enter and the config, stores each
 * one as a file, and writes the index "unreleased". It removes the files that
 * no index has. If a model fails, the index keeps its old file.
 *
 * check() makes the metadata again, and tells each difference from the
 * stored files and the index. Both need the network. A ref is a tag or a
 * commit, so the fetched files do not change.
 */
final readonly class MetadataBuilder
{
    /**
     * Makes the builder with the services that find, fetch, make and store the
     * metadata.
     */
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
     * Fetches each model that the data sets use, writes its metadata file and
     * the index "unreleased", and removes the files that no index has.
     *
     * @return list<string> the problems, or an empty list if the metadata of each model is written
     */
    public function build(?LoggerInterface $logger = null): array
    {
        $logger ??= $this->logger;
        $errors = $this->usage->problems();
        $old = $this->store->index(MetadataStore::UNRELEASED);
        $index = [];

        foreach ($this->usage->locations() as $model => $location) {
            $metadata = $this->metadata($location, $errors);
            if (null === $metadata) {
                if (isset($old[$model])) {
                    $index[$model] = $old[$model];
                }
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
     * Makes the metadata of each model again, and compares it with the stored
     * files and the index. It writes nothing.
     *
     * @return list<string> the differences, or an empty list if the stored metadata fits the code
     */
    public function check(): array
    {
        $errors = $this->usage->problems();
        $locations = $this->usage->locations();
        $index = $this->store->index(MetadataStore::UNRELEASED);

        foreach ($locations as $model => $location) {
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
     * Fetches a model and makes its metadata, with the changes of the config.
     *
     * @param list<string> $errors the errors, to add the errors of the fetch and of the config to
     *
     * @return array<string, mixed>|null the metadata, or null if the fetch failed or the config does not fit the model
     */
    private function metadata(ModelLocation $location, array &$errors): ?array
    {
        try {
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

        return $this->overrides->apply($metadata);
    }
}
