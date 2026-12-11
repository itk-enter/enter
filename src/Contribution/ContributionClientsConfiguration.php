<?php

declare(strict_types=1);

namespace App\Contribution;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

/**
 * The structure of the parameter app.contribution_clients, which is the JSON
 * of the env variable APP_CONTRIBUTION_CLIENTS. See ContributionDataSets.
 *
 * Example:
 *
 *     APP_CONTRIBUTION_CLIENTS='{"park-app": {"title": "Park app",
 *         "publisher": "Some municipality", "contact": "parks@example.com",
 *         "licence": "https://creativecommons.org/publicdomain/zero/1.0/",
 *         "key_hash": "<the SHA-256 hash of the key>"}}'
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
     * The hash of a key: SHA-256, as 64 hexadecimal digits.
     */
    public const string KEY_HASH = '/^[0-9a-f]{64}$/';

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
                    ->scalarNode('key_hash')
                        ->info('The SHA-256 hash of the API key of the client. Without a hash, the client cannot post.')
                        ->defaultNull()
                        ->beforeNormalization()
                            ->ifTrue(static fn (mixed $hash): bool => '' === $hash)
                            ->thenUnset()
                        ->end()
                        ->validate()
                            ->ifTrue(static fn (mixed $hash): bool => null !== $hash && 1 !== preg_match(self::KEY_HASH, (string) $hash))
                            ->thenInvalid('The key hash must be a SHA-256 hash with 64 small hexadecimal digits. Run app:contribution:key to make one.')
                        ->end()
                    ->end()
                ->end()
            ->end();

        return $treeBuilder;
    }
}
