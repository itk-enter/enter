<?php

declare(strict_types=1);

namespace App\ModelMetadata;

use Symfony\Component\Yaml\Yaml;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Reads the type, the version and the description of a data model from its
 * files.
 *
 * The type is the IRI of the model in context.jsonld, as the broker gives it.
 * The version is "$schemaVersion" in schema.json. The description is
 * model.yaml. The repository generates model.yaml from schema.json, and it
 * has the attributes of the common schemas in it already.
 */
final readonly class ModelRepository
{
    /**
     * Makes the repository with the HTTP client that downloads the files of the
     * models.
     */
    public function __construct(
        private HttpClientInterface $client,
    ) {
    }

    /**
     * Gets the type of the model: its IRI in context.jsonld, for example
     * "https://smartdatamodels.org/dataModel.Parking/ParkingSpot".
     *
     * @throws \UnexpectedValueException if context.jsonld has no IRI for the model
     */
    public function type(ModelLocation $location): string
    {
        $context = $this->client->request('GET', $location->contextUrl)->toArray()['@context'] ?? null;
        $term = \is_array($context) ? ($context[$location->model] ?? null) : null;
        $type = \is_array($term) ? ($term['@id'] ?? null) : $term;

        if (!\is_string($type) || !str_contains($type, ':')) {
            throw new \UnexpectedValueException(\sprintf('%s has no IRI for %s.', $location->contextUrl, $location->model));
        }

        return $type;
    }

    /**
     * Gets the version of the model, from "$schemaVersion" in schema.json.
     *
     * @throws \UnexpectedValueException if schema.json has no version, for example "0.0.2"
     */
    public function version(ModelLocation $location): string
    {
        $schema = $this->client->request('GET', $location->schemaUrl)->toArray();
        $version = $schema['$schemaVersion'] ?? null;

        if (!\is_string($version) || 1 !== preg_match(MetadataStore::VERSION, $version)) {
            throw new \UnexpectedValueException(\sprintf('%s has no $schemaVersion of the form "1.2.3".', $location->schemaUrl));
        }

        return $version;
    }

    /**
     * Gets the description of the model.
     *
     * @return array<string, mixed> the description of the model in model.yaml, without the name of the model around it
     *
     * @throws \UnexpectedValueException if model.yaml does not describe the model
     */
    public function modelYaml(ModelLocation $location): array
    {
        $yaml = Yaml::parse($this->client->request('GET', $location->modelUrl)->getContent());
        $description = \is_array($yaml) ? ($yaml[$location->model] ?? null) : null;

        if (!\is_array($description) || !\is_array($description['properties'] ?? null)) {
            throw new \UnexpectedValueException(\sprintf('%s does not describe the properties of %s.', $location->modelUrl, $location->model));
        }

        /* @var array<string, mixed> $description */
        return $description;
    }
}
