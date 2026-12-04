<?php

declare(strict_types=1);

namespace App\ModelMetadata;

use App\Source\ModelContext;

/**
 * Gives the files of each data model in ModelContext, at the version that
 * the sources use. ModelContext gives the folder of each model, with
 * schema.json and model.yaml in it.
 */
final readonly class ModelLocator
{
    /**
     * Makes the locator with the models in ModelContext.
     *
     * @param array<string, array{ref: string, context: string, folder: string}> $models the ref, the context and the
     *                                                                                   folder of each model
     */
    public function __construct(
        private array $models = ModelContext::MODELS,
    ) {
    }

    /**
     * Gets the files of each model, by model, sorted.
     *
     * @return array<string, ModelLocation>
     */
    public function locations(): array
    {
        $locations = [];
        foreach ($this->models as $model => $files) {
            $locations[$model] = new ModelLocation($model, $files['ref'], $files['context'], $files['folder'].'/schema.json', $files['folder'].'/model.yaml');
        }

        ksort($locations);

        return $locations;
    }
}
