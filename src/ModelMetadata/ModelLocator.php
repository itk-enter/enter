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
     * A ref that cannot change: the hash of a commit, or a name with a version.
     */
    private const string FIXED_REF = '/^[0-9a-f]{40}$|\d+\.\d+\.\d+/';

    /**
     * Makes the locator with the models in ModelContext, and refuses a ref that
     * can change.
     *
     * @param array<string, array{ref: string, context: string, folder: string}> $models the ref, the context and the
     *                                                                                   folder of each model
     *
     * @throws \InvalidArgumentException if a ref can change, for example a branch
     */
    public function __construct(
        private array $models = ModelContext::MODELS,
    ) {
        foreach ($models as $model => ['ref' => $ref]) {
            if (1 !== preg_match(self::FIXED_REF, $ref)) {
                throw new \InvalidArgumentException(\sprintf('The ref "%s" of %s can change. Use a tag with a version or a commit.', $ref, $model));
            }
        }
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
