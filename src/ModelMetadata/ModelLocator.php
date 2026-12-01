<?php

declare(strict_types=1);

namespace App\ModelMetadata;

use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Finds the files of the data model of a data set, at the ref that the data
 * set uses.
 *
 * The parameter app.model_locations gives the URLs of the files of each
 * model, with "{ref}" for the ref. People keep this list by hand. Thus the app
 * does not search a repository, and does not guess the files from the
 * context URL.
 *
 * The locator matches the context URL of the data set with the context URL of
 * the model, and takes the ref from the place of "{ref}". The ref must be the
 * hash of a commit, or have a version such as "v1.2.3", for example the tag
 * "Bench/v0.0.1". A branch, for example "main", can change, so the locator
 * refuses it.
 */
final readonly class ModelLocator
{
    /**
     * A ref that cannot change: the hash of a commit, or a name with a version.
     */
    private const string FIXED_REF = '/^[0-9a-f]{40}$|\d+\.\d+\.\d+/';

    /**
     * @var array<string, array{context: string, schema: string, model: string}>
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
        /** @var array<string, array{context: string, schema: string, model: string}> $processed */
        $processed = new Processor()->processConfiguration(new ModelLocationsConfiguration(), [$locations]);
        $this->locations = $processed;
    }

    /**
     * Gets the files of the model at the ref in the context URL.
     *
     * @throws \UnexpectedValueException if the model has no location, or if the context URL does not match the
     *                                   location or has a ref that can change
     */
    public function locate(string $model, string $contextUrl): ModelLocation
    {
        $location = $this->locations[$model]
            ?? throw new \UnexpectedValueException(\sprintf('%s has no location in app.model_locations.', $model));

        [$before, $after] = explode(ModelLocationsConfiguration::REF, $location['context']);
        $pattern = \sprintf('#^%s(.+)%s$#', preg_quote($before, '#'), preg_quote($after, '#'));
        if (1 !== preg_match($pattern, $contextUrl, $matches)) {
            throw new \UnexpectedValueException(\sprintf('The context URL of %s does not match %s: %s', $model, $location['context'], $contextUrl));
        }

        $ref = $matches[1];
        if (1 !== preg_match(self::FIXED_REF, $ref)) {
            throw new \UnexpectedValueException(\sprintf('The context URL of %s has the ref "%s", which can change. Use a tag with a version or a commit.', $model, $ref));
        }

        $url = static fn (string $template): string => str_replace(ModelLocationsConfiguration::REF, $ref, $template);

        return new ModelLocation($model, $ref, $contextUrl, $url($location['schema']), $url($location['model']));
    }
}
