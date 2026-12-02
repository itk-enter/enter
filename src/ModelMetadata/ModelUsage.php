<?php

declare(strict_types=1);

namespace App\ModelMetadata;

use App\DataSetCatalog;

/**
 * Tells which data model, at which ref, each data set uses.
 *
 * A source and a merged data set give their model and their context URL.
 * ModelLocator finds the files of the model in ModelContext.
 */
final readonly class ModelUsage
{
    /**
     * Makes the usage with the list of the data sets and the locator of the
     * models.
     */
    public function __construct(
        private DataSetCatalog $catalog,
        private ModelLocator $locator,
    ) {
    }

    /**
     * Gets the model of each data set, by the id of the data set, with its
     * location. "problem" tells why the location is null.
     *
     * @return array<string, array{model: string, location: ModelLocation|null, problem: string|null}>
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
     * Gets the location of each model that the data sets use, by model, sorted.
     *
     * @return array<string, ModelLocation>
     */
    public function locations(): array
    {
        $locations = [];
        foreach ($this->dataSets() as ['model' => $model, 'location' => $location]) {
            if (null !== $location) {
                $locations[$model] ??= $location;
            }
        }

        ksort($locations);

        return $locations;
    }

    /**
     * Gets the problems of the data sets: a model that is not in ModelContext, or a context URL that is not the
     * context of the model.
     *
     * @return list<string> one problem for each reason, with the data sets
     */
    public function problems(): array
    {
        $problems = [];
        foreach ($this->dataSets() as $id => ['problem' => $problem]) {
            if (null !== $problem) {
                $problems[$problem][] = $id;
            }
        }

        return array_map(static fn (string $problem, array $ids): string => \sprintf('%s Data sets: %s.', $problem, implode(', ', $ids)), array_keys($problems), array_values($problems));
    }

    /**
     * Finds the location of the model of one data set, or tells why there is
     * none.
     *
     * @return array{model: string, location: ModelLocation|null, problem: string|null}
     */
    private function usage(string $model, string $contextUrl): array
    {
        try {
            return ['model' => $model, 'location' => $this->locator->locate($model, $contextUrl), 'problem' => null];
        } catch (\UnexpectedValueException $exception) {
            return ['model' => $model, 'location' => null, 'problem' => $exception->getMessage()];
        }
    }
}
