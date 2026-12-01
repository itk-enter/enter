<?php

declare(strict_types=1);

namespace App\ModelMetadata;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Keeps the metadata of each version of each data model as a JSON file in the
 * repository, in models/{model}/{version}.json.
 *
 * A file does not change after it is made, so that a recipient can read the
 * metadata of an old version. The command app:model:metadata writes the files.
 */
final readonly class MetadataStore
{
    /**
     * The name of a model, for example "PublicToilet".
     */
    public const string MODEL = '/^[A-Za-z][A-Za-z0-9]*$/';

    /**
     * A version, for example "0.0.2".
     */
    public const string VERSION = '/^\d+\.\d+\.\d+$/';

    public function __construct(
        #[Autowire('%kernel.project_dir%/models')]
        private string $directory,
    ) {
    }

    public function has(string $model, string $version): bool
    {
        return is_file($this->path($model, $version));
    }

    /**
     * @return array<string, mixed>|null the metadata, or null if there is no file for the version
     */
    public function read(string $model, string $version): ?array
    {
        if (!$this->has($model, $version)) {
            return null;
        }

        /** @var array<string, mixed> $metadata */
        $metadata = json_decode((string) file_get_contents($this->path($model, $version)), true, flags: \JSON_THROW_ON_ERROR);

        return $metadata;
    }

    /**
     * @param array<string, mixed> $metadata
     */
    public function write(string $model, string $version, array $metadata): void
    {
        $path = $this->path($model, $version);
        if (!is_dir(\dirname($path))) {
            mkdir(\dirname($path), recursive: true);
        }

        file_put_contents($path, self::encode($metadata));
    }

    /**
     * Gets the versions that have a file, for each model.
     *
     * @return array<string, list<string>> the versions of each model, the newest first, sorted by model
     */
    public function all(): array
    {
        $versions = [];
        foreach (glob($this->directory.'/*/*.json') ?: [] as $path) {
            $versions[basename(\dirname($path))][] = basename($path, '.json');
        }

        ksort($versions);
        foreach ($versions as &$list) {
            usort($list, static fn (string $a, string $b): int => version_compare($b, $a));
        }

        return $versions;
    }

    /**
     * Finds the version that has a file made from the folder of a model at
     * one ref. The context URL of a commit has no version in it, so the app
     * finds the version of a data set in the files.
     *
     * @return string|null the version, or null if no file comes from the folder at the ref
     */
    public function versionAt(ModelLocation $location): ?string
    {
        $source = ['repository' => $location->repository, 'path' => $location->path, 'ref' => $location->ref];
        foreach ($this->all()[$location->model] ?? [] as $version) {
            if ($source === ($this->read($location->model, $version)['source'] ?? null)) {
                return $version;
            }
        }

        return null;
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
     * @throws \InvalidArgumentException if the name of the model or the version can point outside the directory
     */
    private function path(string $model, string $version): string
    {
        if (1 !== preg_match(self::MODEL, $model) || 1 !== preg_match(self::VERSION, $version)) {
            throw new \InvalidArgumentException(\sprintf('"%s" version "%s" is not a model and a version.', $model, $version));
        }

        return \sprintf('%s/%s/%s.json', $this->directory, $model, $version);
    }
}
