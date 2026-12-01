<?php

declare(strict_types=1);

namespace App\ModelMetadata;

use App\Conflation\Io\MergedEntityFactory;
use App\SourceImporter\AbstractSourceImporter;

/**
 * Makes the metadata of one version of a data model: the attributes that the
 * data of the model can have, with their types and allowed values.
 *
 * The version is "$schemaVersion" of the model. "source" tells the folder and
 * the ref that the metadata comes from. The app uses it to find the version
 * that a data set uses. The attributes of the model come from model.yaml as
 * they are. Each one is a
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
 *         "source": {"repository": "itk-enter/data-models", "path": "dataModel.PointOfInterest/PublicToilet", "ref": "PublicToilet/v0.0.2"},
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
            'version' => $version,
            'description' => $modelYaml['description'] ?? null,
            'source' => ['repository' => $location->repository, 'path' => $location->path, 'ref' => $location->ref],
            'generatedFrom' => $location->fileUrl('model.yaml'),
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
                'description' => 'Facts from the source that the model has no attribute for. "properties" describes the keys that the data sets of the model give.',
                'type' => 'object',
                'properties' => [
                    MergedEntityFactory::CONFLICTS => [
                        'description' => 'Only on a merged entity. The values that the data sets disagree on, by attribute.',
                        'type' => 'object',
                        'additionalProperties' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'value' => ['description' => 'The value that the data set gives.'],
                                    'dataSet' => ['description' => 'The id of the data set.', 'type' => 'string'],
                                    'entity' => ['description' => 'The id of the entity in the data set.', 'type' => 'string'],
                                ],
                            ],
                        ],
                        'origin' => self::ORIGIN_ENTER,
                    ],
                ],
                'x-ngsi' => ['type' => 'Property'],
                'origin' => self::ORIGIN_ENTER,
            ],
        ];
    }
}
