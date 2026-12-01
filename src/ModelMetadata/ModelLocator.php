<?php

declare(strict_types=1);

namespace App\ModelMetadata;

use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Finds the folder of the data model of a data set, at the ref that the data
 * set uses.
 *
 * The parameter app.model_locations gives the repository and the folder of
 * each model, without a ref. People keep this list by hand. Thus the app does
 * not search a repository, and does not guess the folder from the context URL.
 *
 * The ref comes from the context URL of the data set. It must be a tag, for
 * example "Bench/v0.0.1", or the hash of a commit. A branch, for example
 * "master", can change, so the locator refuses it.
 */
final readonly class ModelLocator
{
    /**
     * A tag of a model, for example "Bench/v0.0.1", or the hash of a commit.
     */
    private const string REF = '(?:[A-Za-z][A-Za-z0-9]*/v\d+\.\d+\.\d+|[0-9a-f]{40})';

    /**
     * @var array<string, array{repository: string, path: string}>
     */
    private array $locations;

    /**
     * @param array<string, mixed> $locations the parameter app.model_locations
     *
     * @throws \Symfony\Component\Config\Definition\Exception\InvalidConfigurationException if the parameter has the
     *                                                                                      wrong structure
     */
    public function __construct(
        #[Autowire(param: 'app.model_locations')]
        array $locations,
    ) {
        /** @var array<string, array{repository: string, path: string}> $processed */
        $processed = new Processor()->processConfiguration(new ModelLocationsConfiguration(), [$locations]);
        $this->locations = $processed;
    }

    /**
     * Gets the folder of the model at the ref in the context URL.
     *
     * @throws \UnexpectedValueException if the model has no location, or if the context URL is not a tag or a commit
     *                                   in the repository of the model
     */
    public function locate(string $model, string $contextUrl): ModelLocation
    {
        $location = $this->locations[$model]
            ?? throw new \UnexpectedValueException(\sprintf('%s has no location in app.model_locations.', $model));

        $pattern = \sprintf('#^https://raw\.githubusercontent\.com/%s/(%s)/(?:.+/)?context\.jsonld$#', preg_quote($location['repository'], '#'), self::REF);
        if (1 !== preg_match($pattern, $contextUrl, $matches)) {
            throw new \UnexpectedValueException(\sprintf('The context URL of %s is not a tag or a commit in %s: %s', $model, $location['repository'], $contextUrl));
        }

        return new ModelLocation($model, $location['repository'], $location['path'], $matches[1]);
    }

    /**
     * Gets the folder of the model, or null if the locator refuses the context URL.
     */
    public function find(string $model, string $contextUrl): ?ModelLocation
    {
        try {
            return $this->locate($model, $contextUrl);
        } catch (\UnexpectedValueException) {
            return null;
        }
    }
}
