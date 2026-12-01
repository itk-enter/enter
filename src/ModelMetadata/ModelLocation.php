<?php

declare(strict_types=1);

namespace App\ModelMetadata;

/**
 * The folder of a data model in a repository on GitHub, at one ref.
 *
 * The repository and the path come from the parameter app.model_locations.
 * The ref comes from the context URL of a data set. The ref is a tag or the
 * hash of a commit, so the files at the ref do not change. The folder holds
 * schema.json and model.yaml of the model.
 *
 * Example: the model "Bench" with the repository "itk-enter/data-models", the
 * path "dataModel.PointOfInterest/Bench" and the ref "Bench/v0.0.1" has its
 * schema at
 * https://raw.githubusercontent.com/itk-enter/data-models/Bench/v0.0.1/dataModel.PointOfInterest/Bench/schema.json
 */
final readonly class ModelLocation
{
    public function __construct(
        public string $model,
        public string $repository,
        public string $path,
        public string $ref,
    ) {
    }

    /**
     * The URL of a file in the folder of the model, for example "schema.json".
     */
    public function fileUrl(string $file): string
    {
        return \sprintf('https://raw.githubusercontent.com/%s/%s/%s/%s', $this->repository, $this->ref, $this->path, $file);
    }
}
