<?php

declare(strict_types=1);

namespace App\ModelMetadata;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

/**
 * The structure of the parameter app.model_locations, in
 * config/packages/model_metadata.yaml. See ModelLocator.
 *
 * Example:
 *
 *     app.model_locations:
 *         Bench: {repository: itk-enter/data-models, path: dataModel.PointOfInterest/Bench}
 */
final class ModelLocationsConfiguration implements ConfigurationInterface
{
    /**
     * A repository on GitHub, for example "itk-enter/data-models".
     */
    public const string REPOSITORY = '#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#';

    /**
     * A folder in a repository, for example "dataModel.PointOfInterest/Bench", without "." or ".." as a part.
     */
    public const string PATH = '#^(?!.*(^|/)\.\.?(/|$))[A-Za-z0-9_.-]+(/[A-Za-z0-9_.-]+)*$#';

    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('model_locations');

        $treeBuilder->getRootNode()
            ->useAttributeAsKey('model')
            ->arrayPrototype()
                ->children()
                    ->scalarNode('repository')
                        ->info('The repository on GitHub, for example "itk-enter/data-models".')
                        ->isRequired()
                        ->validate()
                            ->ifTrue(static fn (mixed $value): bool => !\is_string($value) || 1 !== preg_match(self::REPOSITORY, $value))
                            ->thenInvalid('The repository must be "owner/name". Got %s.')
                        ->end()
                    ->end()
                    ->scalarNode('path')
                        ->info('The folder of the model in the repository, without the ref, for example "dataModel.PointOfInterest/Bench".')
                        ->isRequired()
                        ->validate()
                            ->ifTrue(static fn (mixed $value): bool => !\is_string($value) || 1 !== preg_match(self::PATH, $value))
                            ->thenInvalid('The path must be a folder in the repository, without "/" at the start or the end. Got %s.')
                        ->end()
                    ->end()
                ->end()
            ->end()
            ->validate()
                ->ifTrue(static fn (array $models): bool => [] !== array_filter(array_keys($models), static fn (string|int $key): bool => 1 !== preg_match(MetadataStore::MODEL, (string) $key)))
                ->thenInvalid('Each key must be a model, for example "PublicToilet". Got %s.')
            ->end();

        return $treeBuilder;
    }
}
