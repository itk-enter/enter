<?php

declare(strict_types=1);

namespace App\Contribution;

use App\Source\ModelContext;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

/**
 * The structure of the parameter app.contribution_clients, in
 * config/packages/contributions.yaml. See ContributionDataSets.
 *
 * Example:
 *
 *     app.contribution_clients:
 *         park-app:
 *             title: 'Park app'
 *             publisher: 'Some municipality'
 *             contact: 'parks@example.com'
 *             licence: 'https://creativecommons.org/publicdomain/zero/1.0/'
 *             models: [Bench, PublicToilet]
 */
final class ContributionClientsConfiguration implements ConfigurationInterface
{
    /**
     * The id of a client: small letters and digits, in groups with a hyphen
     * between them. The id is a part of the source id of each data set of the
     * client.
     */
    public const string ID = '/^[a-z0-9]+(-[a-z0-9]+)*$/';

    /**
     * Gives the structure of the parameter app.contribution_clients, with the
     * checks of each value.
     */
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('contribution_clients');

        $treeBuilder->getRootNode()
            // Keep the hyphens in the ids. By default, the processor changes them to underscores.
            ->normalizeKeys(false)
            ->useAttributeAsKey('id')
            ->validate()
                ->ifTrue(static fn (array $clients): bool => [] !== array_filter(array_keys($clients), static fn (int|string $id): bool => 1 !== preg_match(self::ID, (string) $id)))
                ->thenInvalid('The id of each client must have only small letters, digits and hyphens: %s')
            ->end()
            ->arrayPrototype()
                ->children()
                    ->scalarNode('title')
                        ->info('The name of the client, as /sources shows it.')
                        ->isRequired()
                        ->cannotBeEmpty()
                    ->end()
                    ->scalarNode('publisher')
                        ->info('The organisation that publishes the posts of the client.')
                        ->isRequired()
                        ->cannotBeEmpty()
                    ->end()
                    ->scalarNode('contact')
                        ->info('An e-mail address or a URL for questions about the posts.')
                        ->defaultNull()
                    ->end()
                    ->scalarNode('licence')
                        ->info('The URL of the licence of the posts, or null if it is not settled.')
                        ->defaultNull()
                    ->end()
                    ->arrayNode('models')
                        ->info('The models that the client can post. Each one must be in ModelContext::MODELS.')
                        ->isRequired()
                        ->requiresAtLeastOneElement()
                        ->scalarPrototype()
                            ->validate()
                                ->ifNotInArray(array_keys(ModelContext::MODELS))
                                ->thenInvalid('%s is not a model in ModelContext::MODELS.')
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end();

        return $treeBuilder;
    }
}
