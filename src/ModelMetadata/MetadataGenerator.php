<?php

declare(strict_types=1);

namespace App\ModelMetadata;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Makes the metadata of one data model at one ref: the attributes that the
 * data of the model can have, with their types and allowed values.
 *
 * The attributes of the model come from model.yaml as they are. Each one is a
 * JSON Schema, with the NGSI-LD type of the attribute in "x-ngsi". Then the
 * generator adds the attributes that enter puts on each entity, from the
 * parameter app.enter_attributes in config/packages/enter_attributes.yaml.
 * These, and the keys in their "properties", get "origin": "enter". An
 * attribute of the model comes before an attribute of enter with the same
 * name.
 *
 * Example of the result:
 *
 *     {
 *         "model": "PublicToilet",
 *         "modelVersion": "0.0.2",
 *         "description": "A room or small building …",
 *         "source": {"ref": "PublicToilet/v0.0.2", "context": "https://…", "schema": "https://…", "model": "https://…"},
 *         "required": ["id", "type", "location"],
 *         "attributes": {
 *             "accessType": {"type": "string", "enum": ["public", "customers", "permissive"], "x-ngsi": {"type": "Property"}, …},
 *             "sourceId": {"type": "string", "x-ngsi": {"type": "Property"}, "origin": "enter", …}
 *         }
 *     }
 */
final readonly class MetadataGenerator
{
    /**
     * The value of "origin" on an attribute that enter adds, and that the model
     * does not have.
     */
    public const string ORIGIN_ENTER = 'enter';

    /**
     * Makes the generator with the attributes that enter puts on each entity.
     *
     * @param array<string, array<string, mixed>> $enterAttributes the parameter app.enter_attributes: the JSON
     *                                                             Schema of each attribute that enter adds
     */
    public function __construct(
        #[Autowire(param: 'app.enter_attributes')]
        private array $enterAttributes,
    ) {
    }

    /**
     * Makes the metadata of a model at one ref, from its version and its
     * description in model.yaml.
     *
     * @param string               $version   the version of the model, from "$schemaVersion" in schema.json
     * @param array<string, mixed> $modelYaml the description of the model in model.yaml
     *
     * @return array<string, mixed>
     */
    public function generate(ModelLocation $location, string $version, array $modelYaml): array
    {
        /** @var array<string, mixed> $attributes */
        $attributes = $modelYaml['properties'] ?? [];

        return [
            'model' => $location->model,
            'modelVersion' => $version,
            'description' => $modelYaml['description'] ?? null,
            'source' => $location->source(),
            'required' => $modelYaml['required'] ?? [],
            'attributes' => [...$attributes, ...array_diff_key($this->enterAttributes(), $attributes)],
        ];
    }

    /**
     * The attributes that enter puts on each entity, with "origin": "enter" on
     * each attribute and on each key in its "properties".
     *
     * @return array<string, array<string, mixed>>
     */
    public function enterAttributes(): array
    {
        $attributes = [];
        foreach ($this->enterAttributes as $name => $schema) {
            if (\is_array($schema['properties'] ?? null)) {
                $schema['properties'] = array_map(static fn (array $key): array => [...$key, 'origin' => self::ORIGIN_ENTER], $schema['properties']);
            }
            $attributes[$name] = [...$schema, 'origin' => self::ORIGIN_ENTER];
        }

        return $attributes;
    }
}
