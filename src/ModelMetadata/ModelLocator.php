<?php

declare(strict_types=1);

namespace App\ModelMetadata;

use App\Source\ModelContext;

/**
 * Finds the files of the data model of a data set, at the version that the
 * data set uses. ModelContext gives the folder of each model, with
 * schema.json and model.yaml in it.
 *
 * The context URL of a data set must be the context of its model in
 * ModelContext. Thus all the data sets of a model use one version.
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
     * Gets the files of the model of a data set.
     *
     * @throws \UnexpectedValueException if the model is not in ModelContext, or if the context URL is not its context
     */
    public function locate(string $model, string $contextUrl): ModelLocation
    {
        $files = $this->models[$model]
            ?? throw new \UnexpectedValueException(\sprintf('%s is not in ModelContext::MODELS.', $model));

        if ($contextUrl !== $files['context']) {
            throw new \UnexpectedValueException(\sprintf('The context URL of %s is not its context in ModelContext: %s', $model, $contextUrl));
        }

        return new ModelLocation($model, $files['ref'], $files['context'], $files['folder'].'/schema.json', $files['folder'].'/model.yaml');
    }
}
