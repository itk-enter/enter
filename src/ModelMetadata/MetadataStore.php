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
 * Each folder also has index.json. It maps the type of each model, as the
 * broker gives it, to the file of the model.
 *
 * models/index.json lists each version, with the path of its index.
 *
 * Example: the metadata of "Bench" in version v1 is in models/v1/Bench.json,
 * and models/v1/index.json has
 * {"version": "v1", "models": {"https://example.com/Bench": {"model": "Bench",
 * "path": "/models/v1/Bench.json", "modelVersion": "0.0.1"}}}.
 */
final readonly class MetadataStore
{
    /**
     * The name of a model, for example "PublicToilet". It starts with a capital
     * letter, so a model cannot be the index.
     */
    public const string MODEL = '/^[A-Z][A-Za-z0-9]*$/';

    /**
     * The name of the file of the index in each folder, without ".json".
     */
    public const string INDEX = 'index';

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
        return $this->writeFile($this->path((string) $metadata['model']), $metadata);
    }

    /**
     * Makes the index of the version from the files of the models.
     *
     * @return array{version: string, models: array<string, array{model: string, path: string, modelVersion: mixed}>} the
     *                                                                                                                file of each type
     */
    public function index(): array
    {
        $models = [];
        foreach ($this->models() as $model) {
            $metadata = $this->metadata($model) ?? [];
            $models[(string) ($metadata['type'] ?? $model)] = [
                'model' => $model,
                'path' => \sprintf('/models/%s/%s.json', $this->version, $model),
                'modelVersion' => $metadata['modelVersion'] ?? null,
            ];
        }

        return ['version' => $this->version, 'models' => $models];
    }

    /**
     * Reads the index of the version.
     *
     * @return array<string, mixed>|null the index, or null if the version has no index
     */
    public function readIndex(): ?array
    {
        return $this->readFile($this->indexPath());
    }

    /**
     * Writes the index of the version, from the files of the models.
     *
     * @return bool true if the file changed, false if it had the same content
     */
    public function writeIndex(): bool
    {
        return $this->writeFile($this->indexPath(), $this->index());
    }

    /**
     * Lists each version in the directory, with the path of its index.
     *
     * @return array{versions: array<string, string>} the path of the index of each version, sorted by version
     */
    public function versions(): array
    {
        $versions = [];
        foreach (glob($this->directory.'/v*', \GLOB_ONLYDIR) ?: [] as $path) {
            if (1 === preg_match(self::METADATA_VERSION, basename($path))) {
                $versions[basename($path)] = \sprintf('/models/%s/%s.json', basename($path), self::INDEX);
            }
        }
        uksort($versions, strnatcmp(...));

        return ['versions' => $versions];
    }

    /**
     * Reads the list of the versions.
     *
     * @return array<string, mixed>|null the list, or null if the directory has no list
     */
    public function readVersions(): ?array
    {
        return $this->readFile($this->directory.'/'.self::INDEX.'.json');
    }

    /**
     * Writes the list of the versions, from the folders.
     *
     * @return bool true if the file changed, false if it had the same content
     */
    public function writeVersions(): bool
    {
        return $this->writeFile($this->directory.'/'.self::INDEX.'.json', $this->versions());
    }

    /**
     * Gets the metadata of a model in the version.
     *
     * @return array<string, mixed>|null the metadata, or null if the version has no file for the model
     */
    public function metadata(string $model): ?array
    {
        return $this->readFile($this->path($model));
    }

    /**
     * Gets the models that have a file in the version. The index is not a
     * model.
     *
     * @return list<string> the models, sorted
     */
    public function models(): array
    {
        $models = array_values(array_filter(
            array_map(static fn (string $path): string => basename($path, '.json'), glob(\sprintf('%s/%s/*.json', $this->directory, $this->version)) ?: []),
            static fn (string $name): bool => 1 === preg_match(self::MODEL, $name),
        ));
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

    /**
     * Gives the path of the index of the version.
     */
    private function indexPath(): string
    {
        return \sprintf('%s/%s/%s.json', $this->directory, $this->version, self::INDEX);
    }

    /**
     * Reads a JSON file.
     *
     * @return array<string, mixed>|null the data, or null if the file does not exist
     */
    private function readFile(string $path): ?array
    {
        if (!is_file($path)) {
            return null;
        }

        /** @var array<string, mixed> $data */
        $data = json_decode((string) file_get_contents($path), true, flags: \JSON_THROW_ON_ERROR);

        return $data;
    }

    /**
     * Writes a JSON file, and makes its folder if the folder does not exist.
     *
     * @param array<string, mixed> $data
     *
     * @return bool true if the file changed, false if it had the same content
     */
    private function writeFile(string $path, array $data): bool
    {
        $json = self::encode($data);
        if (is_file($path) && file_get_contents($path) === $json) {
            return false;
        }

        if (!is_dir(\dirname($path))) {
            mkdir(\dirname($path), recursive: true);
        }
        file_put_contents($path, $json);

        return true;
    }
}
