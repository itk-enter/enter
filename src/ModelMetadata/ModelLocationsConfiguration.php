<?php

declare(strict_types=1);

namespace App\ModelMetadata;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

/**
 * The structure of the parameter app.model_locations, in
 * config/packages/model_locations.yaml. See ModelLocator.
 *
 * Example:
 *
 *     app.model_locations:
 *         Kiosk:
 *             context: https://example.com/models/{ref}/context.jsonld
 *             schema: https://example.com/models/{ref}/Kiosk/schema.json
 *             model: https://example.com/models/{ref}/Kiosk/model.yaml
 */
final class ModelLocationsConfiguration implements ConfigurationInterface
{
    /**
     * The placeholder of the ref in a URL.
     */
    public const string REF = '{ref}';

    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('model_locations');

        $children = $treeBuilder->getRootNode()
            ->useAttributeAsKey('name')
            ->arrayPrototype()
                ->children();

        foreach (['context' => 'the JSON-LD context', 'schema' => 'schema.json', 'model' => 'model.yaml'] as $name => $file) {
            $children->scalarNode($name)
                ->info(\sprintf('The URL of %s, with %s for the ref.', $file, self::REF))
                ->isRequired()
                ->validate()
                    ->ifTrue(static fn (mixed $value): bool => !\is_string($value) || !str_starts_with($value, 'https://') || 1 !== substr_count($value, self::REF))
                    ->thenInvalid(\sprintf('The URL must start with "https://" and have %s one time. Got %%s.', self::REF))
                ->end()
            ->end();
        }

        $children->end()->end()
            ->validate()
                ->ifTrue(static fn (array $models): bool => [] !== array_filter(array_keys($models), static fn (string|int $key): bool => 1 !== preg_match(MetadataStore::MODEL, (string) $key)))
                ->thenInvalid('Each key must be a model, for example "PublicToilet". Got %s.')
            ->end();

        return $treeBuilder;
    }
}
