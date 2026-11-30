<?php

declare(strict_types=1);

namespace App\ModelMetadata;

use App\DataSetCatalog;

/**
 * Tells which version of which data model each data set uses. A source and a
 * merged data set select the version with their context URL.
 */
final readonly class ModelUsage
{
    public function __construct(
        private DataSetCatalog $catalog,
    ) {
    }

    /**
     * Gets the model and the context URL of each data set.
     *
     * @return array<string, array{model: string, contextUrl: string, version: ModelVersion|null}> by the id of the
     *                                                                                             data set. The version
     *                                                                                             is null if the context
     *                                                                                             is not a tag of the
     *                                                                                             model.
     */
    public function dataSets(): array
    {
        ['sources' => $sources, 'merged' => $merged] = $this->catalog->all();

        $dataSets = [];
        foreach ($sources as $source) {
            $dataSets[$source->definition->id] = self::usage($source->definition->model, $source->definition->contextUrl);
        }
        foreach ($merged as $dataSet) {
            $dataSets[$dataSet->id] = self::usage($dataSet->model, $dataSet->contextUrl);
        }

        return $dataSets;
    }

    /**
     * Gets the versions that the data sets use, with the data sets of each one.
     *
     * @return array<string, array{version: ModelVersion, dataSets: list<string>}> by "model@version", sorted
     */
    public function versions(): array
    {
        $versions = [];
        foreach ($this->dataSets() as $id => ['version' => $version]) {
            if (null !== $version) {
                $key = $version->model.'@'.$version->version;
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
        foreach ($this->versions() as ['version' => $version]) {
            if (!isset($current[$version->model]) || version_compare($version->version, $current[$version->model], '>')) {
                $current[$version->model] = $version->version;
            }
        }

        return $current;
    }

    /**
     * @return array{model: string, contextUrl: string, version: ModelVersion|null}
     */
    private static function usage(string $model, string $contextUrl): array
    {
        return ['model' => $model, 'contextUrl' => $contextUrl, 'version' => ModelVersion::fromContextUrl($model, $contextUrl)];
    }
}
