<?php

declare(strict_types=1);

namespace App\ModelMetadata;

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Errors\ValidationError;
use Opis\JsonSchema\Helper;
use Opis\JsonSchema\Validator;

/**
 * Checks an entity against the metadata of its model, in a version of the
 * metadata that the caller gives.
 *
 * The entity is in the simplified form of NGSI-LD: each attribute has its
 * value, without the object with a type and a value. It has the type of its
 * model, as the short name or as the type that the broker gives.
 *
 * The rules come from the file of the model in models/{version}/. The
 * attributes of the file are JSON Schema, so the validator gives them to
 * opis/json-schema as the properties of an object. It makes no other file.
 * These rules apply:
 *
 * - Each attribute must be an attribute of the model, with a value that its
 *   schema allows.
 * - Each attribute in "required" of the model must be there, except "id" and
 *   "type".
 * - The entity cannot have "id", or an attribute that the application adds,
 *   for example "sourceId". The application sets these.
 *
 * For example, in v1 a Bench has "seats" of the type integer, and requires
 * "location". The entity {"type": "Bench", "seats": "three", "colour": "red"}
 * gets three errors:
 *
 *     [{"path": "/", "message": "The required properties (location) are missing"},
 *      {"path": "/", "message": "Additional object properties are not allowed: colour"},
 *      {"path": "/seats", "message": "The data (string) must match the type: integer"}]
 */
final readonly class EntityValidator
{
    /**
     * The most errors that the validator gives for one entity.
     */
    public const int MAX_ERRORS = 20;

    /**
     * The attributes that the entity has, but that its schema does not check.
     * The validator reads "type" to find the model.
     */
    private const array NOT_IN_SCHEMA = ['id', 'type'];

    /**
     * The keywords that offer alternatives. If no alternative fits, the
     * validator gives one error for the keyword, not one for each alternative.
     */
    private const array ALTERNATIVES = ['oneOf', 'anyOf'];

    public function __construct(
        private MetadataStore $store,
    ) {
    }

    /**
     * Checks an entity against the metadata of its model in a version.
     *
     * @param array<string, mixed> $entity  the entity in the simplified form, with "type"
     * @param string               $version the version of the metadata, for example "v1"
     *
     * @return list<array{path: string, message: string}> the errors, with the JSON Pointer of the value of each one;
     *                                                    empty if the entity fits
     */
    public function validate(array $entity, string $version): array
    {
        if (!\in_array($version, $this->store->versions(), true)) {
            return [self::error('/metadataVersion', \sprintf('The metadata has no version "%s". The latest version is %s.', $version, $this->store->latest() ?? 'none'))];
        }

        $type = $entity['type'] ?? null;
        if (!\is_string($type) || '' === $type) {
            return [self::error('/type', 'The entity has no type.')];
        }

        $model = $this->model($type, $version);
        $metadata = null === $model ? null : $this->store->metadata($model, $version);
        if (null === $metadata) {
            return [self::error('/type', \sprintf('Version %s of the metadata has no model "%s".', $version, $type))];
        }

        $validator = new Validator(max_errors: self::MAX_ERRORS, stop_at_first_error: false);
        $result = $validator->validate(Helper::toJSON((object) array_diff_key($entity, ['type' => true])), Helper::toJSON(self::schema($metadata)));
        $error = $result->error();

        return null === $error ? [] : array_values(array_unique(self::errors($error, new ErrorFormatter()), \SORT_REGULAR));
    }

    /**
     * Finds the model of a type: the short name of a model in the version, or
     * a type that the index of the version maps to a model.
     */
    private function model(string $type, string $version): ?string
    {
        if (1 === preg_match(MetadataStore::MODEL, $type)) {
            return $type;
        }

        $model = $this->store->index($version)['models'][$type]['model'] ?? null;

        return \is_string($model) ? $model : null;
    }

    /**
     * Makes the JSON Schema of an entity from the metadata of its model.
     *
     * @param array<string, mixed> $metadata the metadata of the model, as the file has it
     *
     * @return array<string, mixed>
     */
    private static function schema(array $metadata): array
    {
        /** @var array<string, array<string, mixed>> $attributes */
        $attributes = $metadata['attributes'] ?? [];
        $properties = array_filter(
            array_diff_key($attributes, array_flip(self::NOT_IN_SCHEMA)),
            static fn (array $attribute): bool => MetadataGenerator::ORIGIN_ENTER !== ($attribute['origin'] ?? null),
        );
        $required = array_values(array_intersect(
            array_map(strval(...), (array) ($metadata['required'] ?? [])),
            array_keys($properties),
        ));

        return [
            'type' => 'object',
            'properties' => (object) $properties,
            'required' => $required,
            'additionalProperties' => false,
        ];
    }

    /**
     * The errors of a validation, one for each value that does not fit.
     *
     * An error with sub-errors gives the errors of its sub-errors, except an
     * error of the alternatives, which gives its own message.
     *
     * @return list<array{path: string, message: string}>
     */
    private static function errors(ValidationError $error, ErrorFormatter $formatter): array
    {
        $subErrors = $error->subErrors();
        if ([] === $subErrors || \in_array($error->keyword(), self::ALTERNATIVES, true)) {
            return [self::error('/'.implode('/', $error->data()->fullPath()), $formatter->formatErrorMessage($error))];
        }

        return array_merge(...array_map(static fn (ValidationError $subError): array => self::errors($subError, $formatter), $subErrors));
    }

    /**
     * @return array{path: string, message: string}
     */
    private static function error(string $path, string $message): array
    {
        return ['path' => $path, 'message' => $message];
    }
}
