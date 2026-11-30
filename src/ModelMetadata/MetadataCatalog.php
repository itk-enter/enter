<?php

declare(strict_types=1);

namespace App\ModelMetadata;

use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Gives the metadata of the data models for the endpoints in /models.
 *
 * The current version of a model is the newest version that a data set uses.
 * If no data set uses the model, it is the newest version with a file.
 */
final readonly class MetadataCatalog
{
    public function __construct(
        private MetadataStore $store,
        private MetadataOverrides $overrides,
        private ModelUsage $usage,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    /**
     * Gets each model with metadata, for /models.json.
     *
     * @return list<array{model: string, current: string, url: string, versions: list<array{version: string, url: string}>}>
     */
    public function index(): array
    {
        $models = [];
        foreach ($this->store->all() as $model => $versions) {
            $models[] = [
                'model' => $model,
                'current' => (string) $this->current($model),
                'url' => $this->urlGenerator->generate('app_model', ['model' => $model], UrlGeneratorInterface::ABSOLUTE_URL),
                'versions' => array_map(fn (string $version): array => [
                    'version' => $version,
                    'url' => $this->url($model, $version),
                ], $versions),
            ];
        }

        return $models;
    }

    /**
     * @return string|null the current version of the model, or null if the model has no metadata
     */
    public function current(string $model): ?string
    {
        $versions = $this->store->all()[$model] ?? [];
        $used = $this->usage->current()[$model] ?? null;

        return null !== $used && \in_array($used, $versions, true) ? $used : ($versions[0] ?? null);
    }

    /**
     * Gets the metadata of one version, with the changes of the config app.model_metadata.
     *
     * @return array<string, mixed>|null the metadata, or null if the version has no metadata
     */
    public function metadata(string $model, string $version): ?array
    {
        $metadata = $this->store->read($model, $version);

        return null === $metadata ? null : $this->overrides->apply($metadata);
    }

    /**
     * The absolute URL of the metadata of one version.
     */
    public function url(string $model, string $version): string
    {
        return $this->urlGenerator->generate('app_model_version', ['model' => $model, 'version' => $version], UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
