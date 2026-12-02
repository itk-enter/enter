<?php

declare(strict_types=1);

namespace App\ModelMetadata;

/**
 * The files of one data model at one ref: the JSON-LD context, schema.json
 * and model.yaml.
 *
 * ModelContext gives the ref and the URLs of each model. The ref is a tag or
 * the hash of a commit, so the files at the ref do not change.
 *
 * Example: the model "Bench" with the ref "Bench/v0.0.1" has its schema at
 * https://raw.githubusercontent.com/itk-enter/data-models/Bench/v0.0.1/dataModel.PointOfInterest/Bench/schema.json
 */
final readonly class ModelLocation
{
    /**
     * Makes the location of a model from its ref and the URLs of its files.
     */
    public function __construct(
        public string $model,
        public string $ref,
        public string $contextUrl,
        public string $schemaUrl,
        public string $modelUrl,
    ) {
    }

    /**
     * The URLs and the ref, as the metadata tells them.
     *
     * @return array{ref: string, context: string, schema: string, model: string}
     */
    public function source(): array
    {
        return ['ref' => $this->ref, 'context' => $this->contextUrl, 'schema' => $this->schemaUrl, 'model' => $this->modelUrl];
    }
}
