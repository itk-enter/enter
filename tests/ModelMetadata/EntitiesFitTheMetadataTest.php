<?php

declare(strict_types=1);

namespace App\Tests\ModelMetadata;

use App\Broker\NgsiLdBroker;
use App\Conflation\ConflationManager;
use App\Conflation\ConflationRunner;
use App\Conflation\Io\MergedEntityFactory;
use App\DataSetCatalog;
use App\Geo\Wgs84Transformer;
use App\ModelMetadata\MetadataStore;
use App\Source\SourceInterface;
use App\SourceImporter\AbstractSourceImporter;
use App\SourceImporter\SourceImporterFactory;
use App\SourceManager;
use App\SourceReader\FeedResponse;
use App\SourceReader\SourceReaderInterface;
use App\Test\Fixture\FixtureFiles;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Checks the entities that the app publishes against the metadata of their
 * model in models/, in the newest version.
 *
 * The test imports each test source from its fixture in tests/resources,
 * with the importer of the source and a fake broker. Then it runs each test
 * merge on these entities. Each attribute of an entity must be in the
 * metadata of its model. Each key in
 * additionalInformation must have a description there, with the JSON type of
 * the value. The keys come from app.model_metadata.
 */
class EntitiesFitTheMetadataTest extends KernelTestCase
{
    /**
     * The members of an entity that are not attributes.
     */
    private const array NOT_ATTRIBUTES = ['id', 'type', '@context'];

    public function testTheEntitiesOfEachSourceFitTheMetadata(): void
    {
        $errors = [];
        foreach ($this->importTestSources() as $dataSet => $entities) {
            $errors = [...$errors, ...$this->errors($dataSet, $entities)];
        }

        $this->assertSame([], array_values(array_unique($errors)));
    }

    public function testTheEntitiesOfEachMergeFitTheMetadata(): void
    {
        $features = array_map(static fn (array $entities): array => array_map(self::feature(...), $entities), $this->importTestSources());
        // The importers made the broker service. A new kernel can have the fake broker.
        self::ensureKernelShutdown();
        $container = static::getContainer();
        $container->set(NgsiLdBroker::class, new NgsiLdBroker(new MockHttpClient(static function (string $method, string $url) use ($features): MockResponse {
            parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
            $q = (string) ($query['q'] ?? '');
            // A merge reads its models by type, from every data set that the
            // query does not leave out. Other reads name one data set.
            if (1 === preg_match('/sourceId=="([^"]+)"/', $q, $match)) {
                $found = $features[$match[1]] ?? [];
            } else {
                $found = [];
                foreach ($features as $dataSet => $dataSetFeatures) {
                    if (!str_contains($q, \sprintf('sourceId!="%s"', $dataSet))) {
                        $found = [...$found, ...array_filter($dataSetFeatures, static fn (array $feature): bool => ($feature['properties']['type'] ?? null) === ($query['type'] ?? null))];
                    }
                }
            }

            return new MockResponse(json_encode(['type' => 'FeatureCollection', 'features' => array_values($found)], \JSON_THROW_ON_ERROR));
        }), 'http://broker.example'));

        $runner = $container->get(ConflationRunner::class);
        $factory = $container->get(MergedEntityFactory::class);
        $errors = [];
        $merges = 0;
        foreach ($container->get(ConflationManager::class)->getConflations() as $id => $conflation) {
            if (!str_starts_with($id, 'test:')) {
                continue;
            }

            $run = $runner->run($conflation, publish: false);
            $this->assertNotEmpty($run->entities, \sprintf('%s merged no entities.', $id));
            $entities = array_map(static fn ($entity): array => $factory->create($conflation, $entity)->toPayload([]), $run->entities);
            $errors = [...$errors, ...$this->errors($id, $entities)];
            ++$merges;
        }

        $this->assertGreaterThan(0, $merges);
        $this->assertSame([], array_values(array_unique($errors)));
    }

    /**
     * Compares the entities of one data set with the metadata of its model version.
     *
     * @param list<array<string, mixed>> $entities the entities in normalized NGSI-LD
     *
     * @return list<string> the errors
     */
    private function errors(string $dataSet, array $entities): array
    {
        $found = static::getContainer()->get(DataSetCatalog::class)->find($dataSet);
        $this->assertNotNull($found, \sprintf('%s is not a data set.', $dataSet));
        $model = (string) $found['model'];
        $metadata = static::getContainer()->get(MetadataStore::class)->metadata($model);
        $this->assertNotNull($metadata, \sprintf('%s has no metadata.', $model));

        $name = \sprintf('%s (%s %s)', $dataSet, $model, $metadata['modelVersion']);
        $attributes = (array) $metadata['attributes'];
        /** @var array<string, array<string, mixed>> $keys */
        $keys = $attributes['additionalInformation']['properties'] ?? [];

        $errors = [];
        foreach ($entities as $entity) {
            foreach (array_diff(array_keys($entity), self::NOT_ATTRIBUTES) as $attribute) {
                if (!isset($attributes[$attribute])) {
                    $errors[] = \sprintf('%s: the model has no attribute "%s".', $name, $attribute);
                }
            }

            foreach ($entity['additionalInformation']['value'] ?? [] as $key => $value) {
                $type = $keys[$key]['type'] ?? null;
                $actual = self::type($value);
                if (null === $type) {
                    $errors[] = \sprintf('%s: add the key "%s" (%s) of additionalInformation to app.model_metadata.', $name, $key, $actual);
                } elseif ($type !== $actual && !('number' === $type && 'integer' === $actual)) {
                    $errors[] = \sprintf('%s: the key "%s" of additionalInformation has the type %s, but the value is %s.', $name, $key, $type, $actual);
                }
            }
        }

        return $errors;
    }

    /**
     * Imports each test source from its fixture.
     *
     * @return array<string, list<array<string, mixed>>> the entities in normalized NGSI-LD, by data set
     */
    private function importTestSources(): array
    {
        $container = static::getContainer();
        $factory = $container->get(SourceImporterFactory::class);
        $reader = new readonly class($container->get(FixtureFiles::class)) implements SourceReaderInterface {
            public function __construct(
                private FixtureFiles $fixtures,
            ) {
            }

            public function read(SourceInterface $source): FeedResponse
            {
                $url = $source->definition->accessUrlBase();
                $path = substr($url, (int) strpos($url, '/test/') + \strlen('/test/'));
                $file = $this->fixtures->find($path) ?? throw new \RuntimeException(\sprintf('%s has no fixture at %s.', $source->definition->id, $path));

                return new FeedResponse((string) file_get_contents($file), 'application/json');
            }
        };

        $dataSets = [];
        foreach ($container->get(SourceManager::class)->getSources() as $id => $source) {
            if (!str_starts_with($id, 'test:')) {
                continue;
            }

            $entities = [];
            $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$entities): MockResponse {
                if ('POST' === $method) {
                    $entities = [...$entities, ...json_decode((string) $options['body'], true, flags: \JSON_THROW_ON_ERROR)];

                    return new MockResponse('', ['http_code' => 204]);
                }

                return new MockResponse('[]');
            });

            /** @var class-string<AbstractSourceImporter> $importer */
            $importer = $factory->getSourceImporter($source)::class;
            new $importer($reader, new NgsiLdBroker($client, 'http://broker.example'), new Wgs84Transformer(), [], new NullLogger())->import($source);

            $this->assertNotEmpty($entities, \sprintf('%s made no entities from its fixture.', $id));
            $dataSets[$id] = $entities;
        }

        return $dataSets;
    }

    /**
     * An entity in normalized NGSI-LD as the broker gives it in the simplified GeoJSON format.
     *
     * @param array<string, mixed> $entity
     *
     * @return array<string, mixed>
     */
    private static function feature(array $entity): array
    {
        $properties = ['type' => $entity['type']];
        foreach (array_diff_key($entity, array_flip(self::NOT_ATTRIBUTES)) as $attribute => $value) {
            $properties[$attribute] = $value['value'] ?? $value['object'] ?? null;
        }

        return ['id' => $entity['id'], 'type' => 'Feature', 'geometry' => $entity['location']['value'] ?? null, 'properties' => $properties];
    }

    private static function type(mixed $value): string
    {
        return match (true) {
            \is_int($value) => 'integer',
            \is_float($value) => 'number',
            \is_bool($value) => 'boolean',
            \is_array($value) => array_is_list($value) ? 'array' : 'object',
            default => 'string',
        };
    }
}
