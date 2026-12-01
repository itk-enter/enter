<?php

declare(strict_types=1);

namespace App\ModelMetadata;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Yaml\Yaml;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Reads the version and the description of a data model from the folder of
 * the model on GitHub.
 *
 * The version is "$schemaVersion" in schema.json. The description is
 * model.yaml. The repository generates model.yaml from schema.json, and it
 * has the attributes of the common schemas in it already.
 */
final readonly class ModelRepository
{
    public function __construct(
        #[Autowire(service: 'model_repository.client')]
        private HttpClientInterface $client,
    ) {
    }

    /**
     * Gets the version of the model, from "$schemaVersion" in schema.json.
     *
     * @throws \UnexpectedValueException if schema.json has no version, for example "0.0.2"
     */
    public function version(ModelLocation $location): string
    {
        $schema = $this->client->request('GET', $location->fileUrl('schema.json'))->toArray();
        $version = $schema['$schemaVersion'] ?? null;

        if (!\is_string($version) || 1 !== preg_match(MetadataStore::VERSION, $version)) {
            throw new \UnexpectedValueException(\sprintf('%s has no $schemaVersion of the form "1.2.3".', $location->fileUrl('schema.json')));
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
        $yaml = Yaml::parse($this->client->request('GET', $location->fileUrl('model.yaml'))->getContent());
        $description = \is_array($yaml) ? ($yaml[$location->model] ?? null) : null;

        if (!\is_array($description) || !\is_array($description['properties'] ?? null)) {
            throw new \UnexpectedValueException(\sprintf('%s does not describe the properties of %s.', $location->fileUrl('model.yaml'), $location->model));
        }

        /* @var array<string, mixed> $description */
        return $description;
    }
}
