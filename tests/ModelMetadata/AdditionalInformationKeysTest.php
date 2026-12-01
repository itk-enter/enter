<?php

declare(strict_types=1);

namespace App\Tests\ModelMetadata;

use App\Broker\NgsiLdBroker;
use App\Geo\Wgs84Transformer;
use App\ModelMetadata\MetadataCatalog;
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
 * Checks the keys of additionalInformation in app.model_metadata against the
 * entities that the sources make.
 *
 * The test imports each test source from its fixture in tests/resources, with
 * the importer of the source and a fake broker. Each key that an entity puts
 * in additionalInformation must have a description in the metadata of the
 * model, with the JSON type of the value.
 */
class AdditionalInformationKeysTest extends KernelTestCase
{
    public function testTheMetadataDescribesEachKeyThatTheSourcesGive(): void
    {
        $catalog = static::getContainer()->get(MetadataCatalog::class);
        $errors = [];

        foreach ($this->keys() as $model => $keys) {
            $version = (string) $catalog->current($model);
            $described = $catalog->metadata($model, $version)['attributes']['additionalInformation']['properties'] ?? [];

            foreach ($keys as $key => $types) {
                $type = $described[$key]['type'] ?? null;
                if (null === $type) {
                    $errors[] = \sprintf('%s: add the key "%s" (%s) to app.model_metadata.', $model, $key, implode(', ', array_keys($types)));
                } elseif ([] !== array_diff(array_keys($types), 'number' === $type ? ['number', 'integer'] : [$type])) {
                    $errors[] = \sprintf('%s: the key "%s" has the type %s, but the sources give %s.', $model, $key, $type, implode(', ', array_keys($types)));
                }
            }
        }

        $this->assertSame([], $errors);
    }

    /**
     * Imports each test source and collects the keys of additionalInformation.
     *
     * @return array<string, array<string, array<string, true>>> the JSON types of each key, by model
     */
    private function keys(): array
    {
        $container = static::getContainer();
        $fixtures = $container->get(FixtureFiles::class);
        $factory = $container->get(SourceImporterFactory::class);
        $reader = new readonly class($fixtures) implements SourceReaderInterface {
            public function __construct(
                private FixtureFiles $fixtures,
            ) {
            }

            public function read(SourceInterface $source): FeedResponse
            {
                $path = substr($source->definition->accessUrlBase(), (int) strpos($source->definition->accessUrlBase(), '/test/') + \strlen('/test/'));
                $file = $this->fixtures->find($path) ?? throw new \RuntimeException(\sprintf('%s has no fixture at %s.', $source->definition->id, $path));

                return new FeedResponse((string) file_get_contents($file), 'application/json');
            }
        };

        $keys = [];
        foreach ($container->get(SourceManager::class)->getSources() as $source) {
            if (!str_starts_with($source->definition->id, 'test:')) {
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

            $this->assertNotEmpty($entities, \sprintf('%s made no entities from its fixture.', $source->definition->id));
            foreach ($entities as $entity) {
                foreach ($entity['additionalInformation']['value'] ?? [] as $key => $value) {
                    $keys[$source->definition->model][$key][self::type($value)] = true;
                }
            }
        }

        ksort($keys);

        return $keys;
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
