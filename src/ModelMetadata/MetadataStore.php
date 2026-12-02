<?php

declare(strict_types=1);

namespace App\ModelMetadata;

use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Keeps the metadata of the data models as JSON files in models/.
 *
 * - files/{model}-{date}_{hash}.json: one file for each different metadata.
 *   The date is the day (UTC) when the content appeared first, and the hash
 *   comes from the content. A file never changes. A file that no index has
 *   goes, see prune().
 * - {index}.json, for example unreleased.json: the file of each model.
 *
 * Example: the metadata of "Bench" is in files/Bench-2026-12-01_398e89f1.json,
 * and unreleased.json has {"Bench": "Bench-2026-12-01_398e89f1.json"}.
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

    /**
     * The name of a metadata file, for example "Bench-2026-12-01_398e89f1.json".
     */
    public const string FILE = '/^([A-Za-z][A-Za-z0-9]*)-\d{4}-\d{2}-\d{2}_([0-9a-f]{8})\.json$/';

    /**
     * The name of an index, for example "unreleased" or "releases/1.2.0".
     */
    public const string INDEX = '#^(unreleased|latest|releases/[0-9A-Za-z.-]+)$#';

    /**
     * The index of the metadata of the code that has no release yet.
     */
    public const string UNRELEASED = 'unreleased';

    /**
     * Makes the store for the files in a directory, with a clock for the date
     * in the name of a new file.
     */
    public function __construct(
        #[Autowire('%kernel.project_dir%/models')]
        private string $directory,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Stores the metadata of a model, and gets the name of its file. If a file
     * has the same content, the store uses that file.
     *
     * @param array<string, mixed> $metadata the metadata, with "model"
     */
    public function publish(array $metadata): string
    {
        $model = self::model((string) $metadata['model']);
        $hash = self::hashOf($metadata);
        $existing = glob(\sprintf('%s/files/%s-*_%s.json', $this->directory, $model, $hash)) ?: [];
        if ([] !== $existing) {
            return basename($existing[0]);
        }

        $name = \sprintf('%s-%s_%s.json', $model, $this->clock->now()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d'), $hash);
        $this->writeJson($this->directory.'/files/'.$name, $metadata);

        return $name;
    }

    /**
     * Reads one metadata file by its name.
     *
     * @return array<string, mixed>|null the metadata in a file, or null if the file does not exist
     *
     * @throws \InvalidArgumentException if the name is not the name of a metadata file
     */
    public function file(string $name): ?array
    {
        if (1 !== preg_match(self::FILE, $name)) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not the name of a metadata file.', $name));
        }

        return $this->readJson($this->directory.'/files/'.$name);
    }

    /**
     * Reads an index, for example "unreleased".
     *
     * @return array<string, string> the file of each model in an index, sorted by model
     */
    public function index(string $index): array
    {
        /** @var array<string, string> $files */
        $files = $this->readJson($this->indexPath($index)) ?? [];

        return $files;
    }

    /**
     * Writes an index, sorted by model.
     *
     * @param array<string, string> $files the file of each model
     */
    public function writeIndex(string $index, array $files): void
    {
        ksort($files);
        $this->writeJson($this->indexPath($index), $files);
    }

    /**
     * Removes the metadata files that no index has. A file of a release
     * stays, because the index of the release has it. A file that only the
     * index "unreleased" had, before a change, goes.
     *
     * @return list<string> the names of the removed files
     */
    public function prune(): array
    {
        $kept = [];
        foreach (['unreleased.json', 'latest.json', 'releases/*.json'] as $pattern) {
            foreach (glob($this->directory.'/'.$pattern) ?: [] as $path) {
                $kept = [...$kept, ...array_values($this->index(substr($path, \strlen($this->directory) + 1, -\strlen('.json'))))];
            }
        }

        $removed = [];
        foreach (glob($this->directory.'/files/*.json') ?: [] as $path) {
            if (!\in_array(basename($path), $kept, true)) {
                unlink($path);
                $removed[] = basename($path);
            }
        }

        return $removed;
    }

    /**
     * Gets the metadata of a model in an index.
     *
     * @return array<string, mixed>|null the metadata, or null if the index has no file for the model
     */
    public function metadata(string $model, string $index = self::UNRELEASED): ?array
    {
        $name = $this->index($index)[$model] ?? null;

        return null === $name ? null : $this->file($name);
    }

    /**
     * The hash in the name of a metadata file: the first 8 characters of the SHA-256 of the JSON.
     *
     * @param array<string, mixed> $metadata
     */
    public static function hashOf(array $metadata): string
    {
        return substr(hash('sha256', self::encode($metadata)), 0, 8);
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
     * Gives the path of the file of an index.
     *
     * @throws \InvalidArgumentException if the name is not an index
     */
    private function indexPath(string $index): string
    {
        if (1 !== preg_match(self::INDEX, $index)) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not an index.', $index));
        }

        return \sprintf('%s/%s.json', $this->directory, $index);
    }

    /**
     * Checks that a name is the name of a model, and gives it back.
     *
     * @throws \InvalidArgumentException if the name of the model can point outside the directory
     */
    private static function model(string $model): string
    {
        if (1 !== preg_match(self::MODEL, $model)) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not a model.', $model));
        }

        return $model;
    }

    /**
     * Reads a JSON file.
     *
     * @return array<string, mixed>|null
     */
    private function readJson(string $path): ?array
    {
        if (!is_file($path)) {
            return null;
        }

        /** @var array<string, mixed> $data */
        $data = json_decode((string) file_get_contents($path), true, flags: \JSON_THROW_ON_ERROR);

        return $data;
    }

    /**
     * Writes a JSON file, and makes its directory if the directory does not
     * exist.
     *
     * @param array<string, mixed> $data
     */
    private function writeJson(string $path, array $data): void
    {
        if (!is_dir(\dirname($path))) {
            mkdir(\dirname($path), recursive: true);
        }

        file_put_contents($path, self::encode($data));
    }
}
