<?php

declare(strict_types=1);

namespace App\ModelMetadata;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Makes the metadata of the data models part of a release of enter.
 *
 * The release step calls publish() on the branch of the release. It checks
 * the metadata first, which needs the network. Then it copies the index
 * "unreleased" to models/releases/{release}.json and to
 * models/latest.json, and writes the release to config/packages/release.yaml.
 * The app then links to the files of its release.
 *
 * Example: publish("1.2.0") writes models/releases/1.2.0.json with
 * {"Bench": "Bench-2026-12-01_398e89f1.json", …}, and app.release: '1.2.0'.
 */
final readonly class MetadataRelease
{
    /**
     * The name of a release, for example "1.2.0" or "0.0.1-alpha".
     */
    public const string RELEASE = '/^[0-9A-Za-z][0-9A-Za-z.-]*$/';

    /**
     * The index of the newest release.
     */
    public const string LATEST = 'latest';

    /**
     * Makes the release service with the builder, the store, the release file
     * and the release of the code.
     */
    public function __construct(
        private MetadataBuilder $builder,
        private MetadataStore $store,
        #[Autowire('%kernel.project_dir%/config/packages/release.yaml')]
        private string $configFile,
        #[Autowire(param: 'app.release')]
        private ?string $release,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * The index of the metadata of a release: the index of the release, or "unreleased" if there is no release.
     */
    public static function indexOf(?string $release): string
    {
        return null === $release ? MetadataStore::UNRELEASED : 'releases/'.$release;
    }

    /**
     * Checks the metadata, copies the index "unreleased" to the index of the
     * release and to "latest", and writes the release to the config.
     *
     * @return list<string> the problems, or an empty list if the release has the metadata
     */
    public function publish(string $release, ?LoggerInterface $logger = null): array
    {
        $logger ??= $this->logger;
        if (1 !== preg_match(self::RELEASE, $release)) {
            return [\sprintf('"%s" is not the name of a release.', $release)];
        }

        $errors = $this->builder->check();
        if ([] !== $errors) {
            return $errors;
        }

        $index = $this->store->index(MetadataStore::UNRELEASED);
        $this->store->writeIndex(self::indexOf($release), $index);
        $this->store->writeIndex(self::LATEST, $index);
        file_put_contents($this->configFile, (string) preg_replace('/^    app\.release: .*$/m', \sprintf("    app.release: '%s'", $release), (string) file_get_contents($this->configFile)));
        $logger->info('The metadata of release {release} is in models/{index}.json.', ['release' => $release, 'index' => self::indexOf($release)]);

        return [];
    }

    /**
     * Checks that the release of the code has the metadata of the code.
     *
     * @return list<string> the problems, or an empty list if the release fits
     */
    public function check(): array
    {
        if (null === $this->release) {
            return [];
        }

        $unreleased = $this->store->index(MetadataStore::UNRELEASED);
        $errors = [];
        if ($this->store->index(self::indexOf($this->release)) !== $unreleased) {
            $errors[] = \sprintf('models/%s.json is not models/unreleased.json. Run task models:release.', self::indexOf($this->release));
        }
        if ($this->store->index(self::LATEST) !== $unreleased) {
            $errors[] = 'models/latest.json is not models/unreleased.json. Run task models:release.';
        }

        return $errors;
    }
}
