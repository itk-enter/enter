<?php

declare(strict_types=1);

namespace App\ModelMetadata;

use App\SourceImporter\AbstractSourceImporter;

/**
 * Makes the metadata of one version of a data model: the attributes that the
 * data of the model can have, with their types and allowed values.
 *
 * The attributes of the model come from model.yaml as they are. Each one is a
 * JSON Schema, with the NGSI-LD type of the attribute in "x-ngsi". Then the
 * generator adds the attributes that enter puts on each entity. These have
 * "origin": "enter".
 *
 * Example of the result:
 *
 *     {
 *         "model": "PublicToilet",
 *         "version": "0.0.2",
 *         "description": "A room or small building …",
 *         "generatedFrom": "https://raw.githubusercontent.com/…/PublicToilet/model.yaml",
 *         "required": ["id", "type", "location"],
 *         "attributes": {
 *             "accessType": {"type": "string", "enum": ["public", "customers", "permissive"], "x-ngsi": {"type": "Property"}, …},
 *             "sourceId": {"type": "string", "x-ngsi": {"type": "Property"}, "origin": "enter", …}
 *         }
 *     }
 */
final readonly class MetadataGenerator
{
    public const string ORIGIN_ENTER = 'enter';

    /**
     * @param array<string, mixed> $modelYaml the description of the model in model.yaml
     *
     * @return array<string, mixed>
     */
    public function generate(ModelVersion $model, array $modelYaml): array
    {
        /** @var array<string, mixed> $attributes */
        $attributes = $modelYaml['properties'] ?? [];

        return [
            'model' => $model->model,
            'version' => $model->version,
            'description' => $modelYaml['description'] ?? null,
            'generatedFrom' => $model->modelYamlUrl(),
            'required' => $modelYaml['required'] ?? [],
            'attributes' => [...$attributes, ...array_diff_key(self::enterAttributes(), $attributes)],
        ];
    }

    /**
     * The attributes that enter puts on each entity, in addition to the
     * attributes of the model.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function enterAttributes(): array
    {
        return [
            AbstractSourceImporter::SOURCE_ID_ATTRIBUTE => [
                'description' => 'The id of the data set in enter that the entity comes from, as in /sources.json.',
                'type' => 'string',
                'x-ngsi' => ['type' => 'Property'],
                'origin' => self::ORIGIN_ENTER,
            ],
            'additionalInformation' => [
                'description' => 'Facts from the source that the model has no attribute for. The keys depend on the data set. A merged entity has the key "conflicts", with the values that the data sets disagree on.',
                'type' => 'object',
                'x-ngsi' => ['type' => 'Property'],
                'origin' => self::ORIGIN_ENTER,
            ],
        ];
    }
}
