<?php

declare(strict_types=1);

namespace App\ModelMetadata;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Keeps the metadata of the data models as JSON files in models/, with one
 * folder for each version of the metadata, for example "v1".
 *
 * The highest folder is the newest version. The code uses it. The command
 * app:model:metadata writes a new version when the metadata changes. A folder
 * that is on the base branch never changes.
 *
 * Each folder also has index.json. It maps the type of each model, as the
 * broker gives it, to the file of the model. models/index.json gives the
 * newest version, and lists each version with the path of its index.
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
     * Makes the store for the files in a directory.
     */
    public function __construct(
        #[Autowire('%kernel.project_dir%/models')]
        private string $directory,
    ) {
    }

    /**
     * Gets each version that has a folder.
     *
     * @return list<string> the versions, in the order of their number
     */
    public function versions(): array
    {
        $versions = array_values(array_filter(
            array_map(basename(...), glob($this->directory.'/v*', \GLOB_ONLYDIR) ?: []),
            static fn (string $name): bool => 1 === preg_match(self::METADATA_VERSION, $name),
        ));
        usort($versions, strnatcmp(...));

        return $versions;
    }

    /**
     * The newest version: the version with the highest number.
     *
     * @return string|null the version, or null if there is no version
     */
    public function latest(): ?string
    {
        $versions = $this->versions();

        return [] === $versions ? null : $versions[\count($versions) - 1];
    }

    /**
     * The version after the newest version, or "v1" if there is no version.
     */
    public function next(): string
    {
        return 'v'.((int) substr($this->latest() ?? 'v0', 1) + 1);
    }

    /**
     * Writes the metadata of a model to the folder of a version.
     *
     * @param array<string, mixed> $metadata the metadata, with "model"
     *
     * @return bool true if the file changed, false if it had the same content
     */
    public function write(string $version, array $metadata): bool
    {
        return $this->writeFile($this->path($version, (string) $metadata['model']), $metadata);
    }

    /**
     * Gets the metadata of a model in a version.
     *
     * @param string|null $version the version, or null for the newest version
     *
     * @return array<string, mixed>|null the metadata, or null if the version has no file for the model
     */
    public function metadata(string $model, ?string $version = null): ?array
    {
        $version ??= $this->latest();

        return null === $version ? null : $this->readFile($this->path($version, $model));
    }

    /**
     * Gets the models that have a file in a version. The index is not a model.
     *
     * @param string|null $version the version, or null for the newest version
     *
     * @return list<string> the models, sorted
     */
    public function models(?string $version = null): array
    {
        $version ??= $this->latest();
        if (null === $version) {
            return [];
        }

        $models = array_values(array_filter(
            array_map(static fn (string $path): string => basename($path, '.json'), glob(\dirname($this->path($version, self::INDEX)).'/*.json') ?: []),
            static fn (string $name): bool => 1 === preg_match(self::MODEL, $name),
        ));
        sort($models);

        return $models;
    }

    /**
     * Removes the file of a model from a version.
     */
    public function remove(string $version, string $model): void
    {
        $path = $this->path($version, $model);
        if (is_file($path)) {
            unlink($path);
        }
    }

    /**
     * Makes the index of a version from the files of the models.
     *
     * @return array{version: string, models: array<string, array{model: string, path: string, modelVersion: mixed}>} the
     *                                                                                                                file of each type
     */
    public function index(string $version): array
    {
        $models = [];
        foreach ($this->models($version) as $model) {
            $metadata = $this->metadata($model, $version) ?? [];
            $models[(string) ($metadata['type'] ?? $model)] = [
                'model' => $model,
                'path' => \sprintf('/models/%s/%s.json', $version, $model),
                'modelVersion' => $metadata['modelVersion'] ?? null,
            ];
        }

        return ['version' => $version, 'models' => $models];
    }

    /**
     * Reads the index of a version.
     *
     * @return array<string, mixed>|null the index, or null if the version has no index
     */
    public function readIndex(string $version): ?array
    {
        return $this->readFile($this->path($version, self::INDEX));
    }

    /**
     * Writes the index of a version, from the files of the models.
     *
     * @return bool true if the file changed, false if it had the same content
     */
    public function writeIndex(string $version): bool
    {
        return $this->writeFile($this->path($version, self::INDEX), $this->index($version));
    }

    /**
     * Makes the list of the versions: the index of the newest version, and
     * the index of each version.
     *
     * @return array{latest: string|null, versions: array<string, string>}
     */
    public function listing(): array
    {
        $indexes = [];
        foreach ($this->versions() as $version) {
            $indexes[$version] = \sprintf('/models/%s/%s.json', $version, self::INDEX);
        }
        $latest = $this->latest();

        return ['latest' => null === $latest ? null : $indexes[$latest], 'versions' => $indexes];
    }

    /**
     * Reads the list of the versions in models/index.json.
     *
     * @return array<string, mixed>|null the list, or null if the directory has no list
     */
    public function readListing(): ?array
    {
        return $this->readFile($this->directory.'/'.self::INDEX.'.json');
    }

    /**
     * Writes the list of the versions to models/index.json, from the folders.
     *
     * @return bool true if the file changed, false if it had the same content
     */
    public function writeListing(): bool
    {
        return $this->writeFile($this->directory.'/'.self::INDEX.'.json', $this->listing());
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
     * Gives the path of a file in the folder of a version: a model, or the
     * index.
     *
     * @throws \InvalidArgumentException if the version or the name can point outside the directory
     */
    private function path(string $version, string $name): string
    {
        if (1 !== preg_match(self::METADATA_VERSION, $version)) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not a version of the metadata.', $version));
        }
        if (self::INDEX !== $name && 1 !== preg_match(self::MODEL, $name)) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not a model.', $name));
        }

        return \sprintf('%s/%s/%s.json', $this->directory, $version, $name);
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
