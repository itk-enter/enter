<?php

declare(strict_types=1);

namespace App\ModelMetadata;

/**
 * One version of a data model in a repository of data models on GitHub.
 *
 * The repository has a tag for each version of each model, for example
 * "PublicToilet/v0.0.2". A data set selects a version with the URL of the
 * JSON-LD context at that tag. The file model.yaml at the tag describes the
 * attributes of the model.
 *
 * Example: the context URL
 * https://raw.githubusercontent.com/itk-enter/data-models/PublicToilet/v0.0.2/dataModel.PointOfInterest/context.jsonld
 * gives the model "PublicToilet", the version "0.0.2", the repository
 * "itk-enter/data-models" and the domain "dataModel.PointOfInterest".
 */
final readonly class ModelVersion
{
    private const string CONTEXT_URL = '#^https://raw\.githubusercontent\.com/([^/]+/[^/]+)/([^/]+)/v(\d+\.\d+\.\d+)/(.+)/context\.jsonld$#';

    public function __construct(
        public string $model,
        public string $version,
        public string $repository,
        public string $domain,
    ) {
    }

    /**
     * Reads the version from the context URL of a data set.
     *
     * @return self|null the version, or null if the URL is not a tag of the model in a repository on GitHub, for
     *                   example a branch such as "master"
     */
    public static function fromContextUrl(string $model, string $contextUrl): ?self
    {
        if (1 !== preg_match(self::CONTEXT_URL, $contextUrl, $matches) || $matches[2] !== $model) {
            return null;
        }

        return new self($model, $matches[3], $matches[1], $matches[4]);
    }

    /**
     * The same model in the same repository, at another version.
     */
    public function withVersion(string $version): self
    {
        return new self($this->model, $version, $this->repository, $this->domain);
    }

    /**
     * The name of the tag of this version, for example "PublicToilet/v0.0.2".
     */
    public function tag(): string
    {
        return \sprintf('%s/v%s', $this->model, $this->version);
    }

    /**
     * The URL of the file model.yaml at the tag of this version.
     */
    public function modelYamlUrl(): string
    {
        return \sprintf('https://raw.githubusercontent.com/%s/%s/%s/%s/model.yaml', $this->repository, $this->tag(), $this->domain, $this->model);
    }
}
