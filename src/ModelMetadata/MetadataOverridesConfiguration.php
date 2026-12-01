<?php

declare(strict_types=1);

namespace App\ModelMetadata;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

/**
 * The structure of the parameter app.model_metadata, in
 * config/packages/model_metadata.yaml. See MetadataOverrides.
 *
 * Example:
 *
 *     app.model_metadata:
 *         SomeModel:
 *             omit: [someAttribute]
 *             attributes:
 *                 someStringAttribute: {enum: ['a', 'b']}
 *             additionalInformation:
 *                 someKey: {type: string, description: 'What the key holds.'}
 *         SomeModel@0.0.1:
 *             omit: [otherAttribute]
 */
final class MetadataOverridesConfiguration implements ConfigurationInterface
{
    /**
     * A model, for example "PublicToilet", or one version of a model, for example "PublicToilet@0.0.2".
     */
    public const string KEY = '/^[A-Za-z][A-Za-z0-9]*(@\d+\.\d+\.\d+)?$/';

    /**
     * The JSON types that a key of additionalInformation can have.
     */
    public const array TYPES = ['string', 'number', 'integer', 'boolean', 'object', 'array'];

    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('model_metadata');

        $treeBuilder->getRootNode()
            ->useAttributeAsKey('model')
            ->arrayPrototype()
                ->children()
                    ->arrayNode('omit')
                        ->info('The attributes that the metadata leaves out.')
                        ->scalarPrototype()->cannotBeEmpty()->end()
                        ->defaultValue([])
                    ->end()
                    ->arrayNode('attributes')
                        ->info('The allowed values of attributes, by attribute.')
                        ->useAttributeAsKey('attribute')
                        ->arrayPrototype()
                            ->children()
                                ->arrayNode('enum')
                                    ->info('The values that the attribute can have.')
                                    ->isRequired()
                                    ->requiresAtLeastOneElement()
                                    ->scalarPrototype()->end()
                                ->end()
                            ->end()
                        ->end()
                        ->defaultValue([])
                    ->end()
                    ->arrayNode('additionalInformation')
                        ->info('The keys of additionalInformation that the data sets of the model give, by key.')
                        ->useAttributeAsKey('key')
                        ->arrayPrototype()
                            ->children()
                                ->enumNode('type')
                                    ->info('The JSON type of the value.')
                                    ->values(self::TYPES)
                                    ->isRequired()
                                ->end()
                                ->scalarNode('description')
                                    ->info('What the key holds.')
                                    ->defaultNull()
                                ->end()
                                ->arrayNode('enum')
                                    ->info('The values that the key can have. Empty if any value is possible.')
                                    ->scalarPrototype()->end()
                                ->end()
                            ->end()
                        ->end()
                        ->defaultValue([])
                    ->end()
                ->end()
            ->end()
            ->validate()
                ->ifTrue(static fn (array $models): bool => [] !== array_filter(array_keys($models), static fn (string|int $key): bool => 1 !== preg_match(self::KEY, (string) $key)))
                ->thenInvalid('Each key must be a model, for example "PublicToilet", or a model and a version, for example "PublicToilet@0.0.2". Got %s.')
            ->end();

        return $treeBuilder;
    }
}
