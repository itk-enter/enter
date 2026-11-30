<?php

declare(strict_types=1);

namespace App\ModelMetadata;

use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Changes the metadata of a model as the parameter app.model_metadata tells.
 * The files in models/ stay a copy of the model. The changes apply when the
 * metadata is served.
 *
 * Two changes are possible:
 *
 * - "omit" leaves attributes out of the metadata.
 * - "enum" on an attribute gives the values that the attribute can have. On a
 *   string, it makes the string an enum. On an enum, or an array of an enum,
 *   it must be a subset of the values of the model.
 *
 * An entry for a model applies to each version. An entry for "model@version"
 * applies to that version only, and comes after the entry for the model.
 *
 * The result tells what changed: "omitted" lists the omitted attributes, and
 * each changed attribute has "overridden": ["enum"].
 */
final readonly class MetadataOverrides
{
    /**
     * @var array<string, array{omit: list<string>, attributes: array<string, array{enum: list<scalar>}>}>
     */
    private array $config;

    /**
     * @param array<string, mixed> $config the parameter app.model_metadata
     *
     * @throws \Symfony\Component\Config\Definition\Exception\InvalidConfigurationException if the parameter has the
     *                                                                                      wrong structure
     */
    public function __construct(
        #[Autowire(param: 'app.model_metadata')]
        array $config,
    ) {
        /** @var array<string, array{omit: list<string>, attributes: array<string, array{enum: list<scalar>}>}> $processed */
        $processed = new Processor()->processConfiguration(new MetadataOverridesConfiguration(), [$config]);
        $this->config = $processed;
    }

    /**
     * Gets the errors of the config for the metadata of one version: an
     * attribute that the version does not have, a required attribute that is
     * omitted, or an enum that the attribute cannot have.
     *
     * @param array<string, mixed> $metadata the metadata from MetadataStore
     *
     * @return list<string> the errors, or an empty list if the config fits the version
     */
    public function violations(array $metadata): array
    {
        ['omit' => $omit, 'attributes' => $enums] = $this->entry((string) $metadata['model'], (string) $metadata['version']);
        /** @var array<string, array<string, mixed>> $attributes */
        $attributes = $metadata['attributes'];
        /** @var list<string> $required */
        $required = $metadata['required'];
        $name = $metadata['model'].'@'.$metadata['version'];

        $violations = [];
        foreach ($omit as $attribute) {
            if (!isset($attributes[$attribute])) {
                $violations[] = \sprintf('%s has no attribute "%s" to omit.', $name, $attribute);
            } elseif (\in_array($attribute, $required, true)) {
                $violations[] = \sprintf('%s cannot omit "%s", because the model requires it.', $name, $attribute);
            }
        }

        foreach ($enums as $attribute => ['enum' => $enum]) {
            $schema = $attributes[$attribute] ?? null;
            $allowed = null === $schema ? null : self::enumOf($schema);
            $violations[] = match (true) {
                null === $schema => \sprintf('%s has no attribute "%s" to give an enum.', $name, $attribute),
                false === $allowed => \sprintf('%s: "%s" is not a string or an enum, so it cannot have an enum.', $name, $attribute),
                \is_array($allowed) && [] !== array_diff($enum, $allowed) => \sprintf('%s: the enum of "%s" can only have values of the model: %s.', $name, $attribute, implode(', ', $allowed)),
                default => null,
            };
        }

        return array_values(array_filter($violations));
    }

    /**
     * Applies the config to the metadata of one version.
     *
     * @param array<string, mixed> $metadata the metadata from MetadataStore
     *
     * @return array<string, mixed> the metadata with the changes, and "omitted"
     *
     * @throws \LogicException if the config does not fit the version, see violations()
     */
    public function apply(array $metadata): array
    {
        $violations = $this->violations($metadata);
        if ([] !== $violations) {
            throw new \LogicException('The config app.model_metadata does not fit the model: '.implode(' ', $violations));
        }

        ['omit' => $omit, 'attributes' => $enums] = $this->entry((string) $metadata['model'], (string) $metadata['version']);
        /** @var array<string, array<string, mixed>> $attributes */
        $attributes = array_diff_key($metadata['attributes'], array_flip($omit));

        foreach ($enums as $attribute => ['enum' => $enum]) {
            if (\is_array($attributes[$attribute]['items'] ?? null)) {
                $attributes[$attribute]['items']['enum'] = $enum;
            } else {
                $attributes[$attribute]['enum'] = $enum;
            }
            $attributes[$attribute]['overridden'] = ['enum'];
        }

        sort($omit);

        return [...$metadata, 'omitted' => $omit, 'attributes' => $attributes];
    }

    /**
     * The entry for the model and the entry for the version together.
     *
     * @return array{omit: list<string>, attributes: array<string, array{enum: list<scalar>}>}
     */
    private function entry(string $model, string $version): array
    {
        $forModel = $this->config[$model] ?? ['omit' => [], 'attributes' => []];
        $forVersion = $this->config[$model.'@'.$version] ?? ['omit' => [], 'attributes' => []];

        return [
            'omit' => array_values(array_unique([...$forModel['omit'], ...$forVersion['omit']])),
            'attributes' => [...$forModel['attributes'], ...$forVersion['attributes']],
        ];
    }

    /**
     * The values that an attribute allows.
     *
     * @param array<string, mixed> $schema the JSON Schema of the attribute
     *
     * @return list<scalar>|false|null the values of its enum, or of the enum of its items. Null for a string without
     *                                 an enum. False if the attribute cannot have an enum.
     */
    private static function enumOf(array $schema): array|false|null
    {
        $items = \is_array($schema['items'] ?? null) ? $schema['items'] : null;

        return match (true) {
            \is_array($schema['enum'] ?? null) => array_values($schema['enum']),
            null !== $items && \is_array($items['enum'] ?? null) => array_values($items['enum']),
            'string' === ($schema['type'] ?? null) => null,
            default => false,
        };
    }
}
