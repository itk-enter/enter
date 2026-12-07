<?php

declare(strict_types=1);

namespace App\Tests\SourceImporter;

use App\Broker\NgsiLdBroker;
use App\Conflation\Conflation;
use App\Conflation\Data\MergedEntity;
use App\Conflation\Io\ConflationFetcher;
use App\Conflation\Io\MergedEntityFactory;
use App\Conflation\MergeByLocation\OneToOneClosestFirst;
use App\Geo\Wgs84Transformer;
use App\ModelMetadata\MetadataStore;
use App\Source\MtmSpatialMaps\OnStreetParking;
use App\Source\SourceInterface;
use App\SourceImporter\AbstractSourceImporter;
use App\SourceImporter\GetJsonSourceImporter;
use App\SourceReader\FeedResponse;
use App\SourceReader\SourceReaderInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Tests that each entity tells the newest version of the metadata when the
 * app made it. The store has the versions v1 and v3 in a temporary directory.
 */
class MetadataVersionAttributeTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/metadata-version-'.bin2hex(random_bytes(4));
        $store = new MetadataStore($this->directory);
        $store->write('v1', ['model' => 'Kiosk']);
        $store->write('v3', ['model' => 'Kiosk']);
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
    }

    public function testTheImportGivesEachEntityTheMetadataVersion(): void
    {
        $this->assertSame(['type' => 'Property', 'value' => 'v3'], $this->import(new MetadataStore($this->directory))[AbstractSourceImporter::METADATA_VERSION_ATTRIBUTE] ?? null);
    }

    public function testTheImportGivesNoMetadataVersionWithoutOne(): void
    {
        $this->assertArrayNotHasKey(AbstractSourceImporter::METADATA_VERSION_ATTRIBUTE, $this->import(null));
    }

    public function testAMergeGivesEachMergedEntityTheMetadataVersion(): void
    {
        $entity = new MergedEntity('urn:ngsi-ld:PublicToilet:a-1', ['type' => 'Point', 'coordinates' => [10.21, 56.15]], [], ['urn:ngsi-ld:PublicToilet:a-1']);
        $conflation = new Conflation(
            id: 'merged-public-toilets',
            title: 'Merged toilets',
            description: 'Toilets merged from several data sets.',
            resultModel: 'PublicToilet',
            defining: ['PublicToilet'],
            mergeByLocation: new OneToOneClosestFirst(radius: 10.0),
        );

        $this->assertSame(['type' => 'Property', 'value' => 'v3'], new MergedEntityFactory(new MetadataStore($this->directory))->create($conflation, $entity)->toPayload([])[AbstractSourceImporter::METADATA_VERSION_ATTRIBUTE] ?? null);
        $this->assertArrayNotHasKey(AbstractSourceImporter::METADATA_VERSION_ATTRIBUTE, new MergedEntityFactory()->create($conflation, $entity)->toPayload([]));
    }

    public function testAMergeDoesNotCompareTheMetadataVersionsOfTheRecords(): void
    {
        $this->assertContains(AbstractSourceImporter::METADATA_VERSION_ATTRIBUTE, ConflationFetcher::LEFT_OUT);
    }

    /**
     * Imports one on-street site into a broker that accepts each request.
     *
     * @return array<string, mixed> the upserted entity
     */
    private function import(?MetadataStore $metadataStore): array
    {
        $upserted = [];
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$upserted): MockResponse {
            if ('POST' === $method) {
                $upserted = json_decode((string) $options['body'], true, flags: \JSON_THROW_ON_ERROR);

                return new MockResponse('', ['http_code' => 204]);
            }

            return new MockResponse('[]');
        });
        $reader = new readonly class implements SourceReaderInterface {
            public function read(SourceInterface $source): FeedResponse
            {
                return new FeedResponse(json_encode(['type' => 'FeatureCollection', 'features' => [[
                    'type' => 'Feature',
                    'geometry' => ['type' => 'Point', 'coordinates' => [575000, 6225000]],
                    'properties' => ['mi_prinx' => 1, 'vejnavn' => 'Gade', 'husnnr' => '1', 'invalidepladser' => 2],
                ]]], \JSON_THROW_ON_ERROR), 'application/json');
            }
        };

        new GetJsonSourceImporter($reader, new NgsiLdBroker($client, 'http://broker.example'), new Wgs84Transformer(), [], new NullLogger(), metadataStore: $metadataStore)->import(new OnStreetParking());

        self::assertCount(1, $upserted);

        return $upserted[0];
    }
}
