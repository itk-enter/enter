<?php

declare(strict_types=1);

namespace App\ModelMetadata;

use App\DataSetCatalog;

/**
 * Tells which version of which data model each data set uses.
 *
 * A source and a merged data set select the version with their context URL.
 * The URL gives the ref: a tag or a commit. ModelLocator finds the folder of
 * the model at the ref. The version is in the metadata file that the command
 * app:model:metadata made from that folder, so this class needs no network.
 */
final readonly class ModelUsage
{
    public function __construct(
        private DataSetCatalog $catalog,
        private ModelLocator $locator,
        private MetadataStore $store,
    ) {
    }

    /**
     * Gets the model of each data set, by the id of the data set, with its
     * folder and its version. "problem" tells why the location is null. The
     * version is null if no file comes from the location.
     *
     * @return array<string, array{model: string, contextUrl: string, location: ModelLocation|null, problem: string|null, version: string|null}>
     */
    public function dataSets(): array
    {
        ['sources' => $sources, 'merged' => $merged] = $this->catalog->all();

        $dataSets = [];
        foreach ($sources as $source) {
            $dataSets[$source->definition->id] = $this->usage($source->definition->model, $source->definition->contextUrl);
        }
        foreach ($merged as $dataSet) {
            $dataSets[$dataSet->id] = $this->usage($dataSet->model, $dataSet->contextUrl);
        }

        return $dataSets;
    }

    /**
     * Gets each folder and ref that the data sets use, with the data sets of each one.
     *
     * @return array<string, array{location: ModelLocation, dataSets: list<string>}> by "model ref", sorted
     */
    public function locations(): array
    {
        $locations = [];
        foreach ($this->dataSets() as $id => ['location' => $location]) {
            if (null !== $location) {
                $key = $location->model.' '.$location->ref;
                $locations[$key]['location'] = $location;
                $locations[$key]['dataSets'][] = $id;
            }
        }

        ksort($locations);

        return $locations;
    }

    /**
     * Gets the versions with a file that the data sets use, with the data sets of each one.
     *
     * @return array<string, array{model: string, version: string, dataSets: list<string>}> by "model@version", sorted
     */
    public function versions(): array
    {
        $versions = [];
        foreach ($this->dataSets() as $id => ['model' => $model, 'version' => $version]) {
            if (null !== $version) {
                $key = $model.'@'.$version;
                $versions[$key]['model'] = $model;
                $versions[$key]['version'] = $version;
                $versions[$key]['dataSets'][] = $id;
            }
        }

        ksort($versions);

        return $versions;
    }

    /**
     * Gets the newest version of each model that a data set uses.
     *
     * @return array<string, string> the version, by model
     */
    public function current(): array
    {
        $current = [];
        foreach ($this->versions() as ['model' => $model, 'version' => $version]) {
            if (!isset($current[$model]) || version_compare($version, $current[$model], '>')) {
                $current[$model] = $version;
            }
        }

        return $current;
    }

    /**
     * @return array{model: string, contextUrl: string, location: ModelLocation|null, problem: string|null, version: string|null}
     */
    private function usage(string $model, string $contextUrl): array
    {
        try {
            $location = $this->locator->locate($model, $contextUrl);
        } catch (\UnexpectedValueException $exception) {
            return ['model' => $model, 'contextUrl' => $contextUrl, 'location' => null, 'problem' => $exception->getMessage(), 'version' => null];
        }

        return ['model' => $model, 'contextUrl' => $contextUrl, 'location' => $location, 'problem' => null, 'version' => $this->store->versionAt($location)];
    }
}
