<?php

declare(strict_types=1);

namespace App\ModelMetadata;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Keeps the metadata of the data models as JSON files in models/, with one
 * folder for each version of the metadata.
 *
 * The version is APP_MODELS_VERSION in .env, for example "v1". The command
 * app:model:metadata writes the folder of that version. A folder that is on
 * the base branch never changes. To change the metadata, raise the version.
 *
 * Example: the metadata of "Bench" in version v1 is in models/v1/Bench.json.
 */
final readonly class MetadataStore
{
    /**
     * The name of a model, for example "PublicToilet".
     */
    public const string MODEL = '/^[A-Za-z][A-Za-z0-9]*$/';

    /**
     * The version of a model, for example "0.0.2".
     */
    public const string VERSION = '/^\d+\.\d+\.\d+$/';

    /**
     * The version of the metadata, for example "v1".
     */
    public const string METADATA_VERSION = '/^v\d+$/';

    /**
     * Makes the store for the files in a directory, with the version of the
     * metadata that the code uses.
     *
     * @throws \InvalidArgumentException if the version is not of the form "v1"
     */
    public function __construct(
        #[Autowire('%kernel.project_dir%/models')]
        private string $directory,
        #[Autowire(env: 'APP_MODELS_VERSION')]
        private string $version,
    ) {
        if (1 !== preg_match(self::METADATA_VERSION, $version)) {
            throw new \InvalidArgumentException(\sprintf('APP_MODELS_VERSION is "%s", but it must be of the form "v1".', $version));
        }
    }

    /**
     * The version of the metadata that the code uses, for example "v1".
     */
    public function version(): string
    {
        return $this->version;
    }

    /**
     * Writes the metadata of a model to the folder of the version.
     *
     * @param array<string, mixed> $metadata the metadata, with "model"
     *
     * @return bool true if the file changed, false if it had the same content
     */
    public function write(array $metadata): bool
    {
        $path = $this->path((string) $metadata['model']);
        $json = self::encode($metadata);
        if (is_file($path) && file_get_contents($path) === $json) {
            return false;
        }

        if (!is_dir(\dirname($path))) {
            mkdir(\dirname($path), recursive: true);
        }
        file_put_contents($path, $json);

        return true;
    }

    /**
     * Gets the metadata of a model in the version.
     *
     * @return array<string, mixed>|null the metadata, or null if the version has no file for the model
     */
    public function metadata(string $model): ?array
    {
        $path = $this->path($model);
        if (!is_file($path)) {
            return null;
        }

        /** @var array<string, mixed> $data */
        $data = json_decode((string) file_get_contents($path), true, flags: \JSON_THROW_ON_ERROR);

        return $data;
    }

    /**
     * Gets the models that have a file in the version.
     *
     * @return list<string> the models, sorted
     */
    public function models(): array
    {
        $models = array_map(
            static fn (string $path): string => basename($path, '.json'),
            glob(\sprintf('%s/%s/*.json', $this->directory, $this->version)) ?: [],
        );
        sort($models);

        return $models;
    }

    /**
     * Removes the file of a model from the version.
     */
    public function remove(string $model): void
    {
        $path = $this->path($model);
        if (is_file($path)) {
            unlink($path);
        }
    }

    /**
     * The JSON of the metadata, as the file has it.
     *
     * @param array<string, mixed> $metadata
     */
    public static function encode(array $metadata): string
    {
        return json_encode($metadata, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR)."\n";
    }

    /**
     * Gives the path of the file of a model in the version.
     *
     * @throws \InvalidArgumentException if the name of the model can point outside the directory
     */
    private function path(string $model): string
    {
        if (1 !== preg_match(self::MODEL, $model)) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not a model.', $model));
        }

        return \sprintf('%s/%s/%s.json', $this->directory, $this->version, $model);
    }
}
