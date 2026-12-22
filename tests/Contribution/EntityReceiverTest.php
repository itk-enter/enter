<?php

declare(strict_types=1);

namespace App\Tests\Contribution;

use App\Broker\NgsiLdBroker;
use App\Contribution\ContributionDataSets;
use App\Contribution\EntityFactory;
use App\Contribution\EntityNotReceivedException;
use App\Contribution\EntityReceiver;
use App\ModelMetadata\EntityValidator;
use App\ModelMetadata\MetadataStore;
use App\Source\ModelContext;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Tests EntityReceiver with a temporary store of metadata. The store has a
 * Bench with a relationship and no context, and a Kiosk that no client can
 * post, because ModelContext does not have it.
 */
class EntityReceiverTest extends TestCase
{
    private string $directory;

    /**
     * The entities that the broker got.
     *
     * @var list<array<string, mixed>>
     */
    private array $upserted = [];

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/post-receiver-'.bin2hex(random_bytes(4));
        $store = new MetadataStore($this->directory);
        $location = ['type' => 'object', 'x-ngsi' => ['type' => 'GeoProperty']];
        $store->write('v1', ['model' => 'Bench', 'type' => 'https://example.com/Bench', 'required' => ['id', 'type', 'location'], 'attributes' => [
            'location' => $location,
            'details' => ['type' => 'object'],
            'refPark' => ['type' => 'string', 'x-ngsi' => ['type' => 'Relationship']],
        ]]);
        $store->write('v1', ['model' => 'Kiosk', 'type' => 'https://example.com/Kiosk', 'required' => ['location'], 'attributes' => ['location' => $location]]);
        $store->writeIndex('v1');
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
    }

    public function testARelationshipHasAnObjectAndTheContextOfTheDataSetIsTheFallback(): void
    {
        $id = $this->receiver()->receive(self::json(['type' => 'https://example.com/Bench', 'refPark' => 'urn:ngsi-ld:Park:1']), 'enter-maps');

        $entity = $this->upserted[0];
        $this->assertSame($id, $entity['id']);
        $this->assertSame(['type' => 'Relationship', 'object' => 'urn:ngsi-ld:Park:1'], $entity['refPark']);
        $this->assertSame(['type' => 'GeoProperty', 'value' => ['type' => 'Point', 'coordinates' => [10.2, 56.1]]], $entity['location']);
        $this->assertSame([ModelContext::BENCH, 'https://example.com/core.jsonld'], $entity['@context']);
        $this->assertSame(['post' => substr($id, -36), 'time' => '2026-12-15T10:00:00+00:00'], $entity['additionalInformation']['value'][EntityFactory::CONTRIBUTION_KEY]);
    }

    public function testAModelThatNoClientCanPostIsRefused(): void
    {
        $exception = $this->refusal(self::json(['type' => 'https://example.com/Kiosk']));

        $this->assertSame(422, $exception->status);
        $this->assertSame([['path' => '/type', 'message' => 'The application does not take posts of the model Kiosk.']], $exception->errors);
    }

    public function testAKeyThatTheBrokerDropsIsRefused(): void
    {
        $exception = $this->refusal(self::json(['type' => 'https://example.com/Bench', 'details' => ['createdAt' => 'yesterday']]));

        $this->assertSame(422, $exception->status);
        $this->assertSame('/', $exception->errors[0]['path']);
        $this->assertStringContainsString('createdAt', $exception->errors[0]['message']);
        $this->assertSame([], $this->upserted);
    }

    public function testAVersionWithoutMetadataGivesNoLatestVersion(): void
    {
        new Filesystem()->remove($this->directory);
        $exception = $this->refusal('{"type": "https://example.com/Bench"}');

        $this->assertSame([['path' => '/metadataVersion', 'message' => 'The post has no metadataVersion. The latest version is none.']], $exception->errors);
    }

    private function receiver(): EntityReceiver
    {
        $store = new MetadataStore($this->directory);
        $broker = new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            /** @var list<array<string, mixed>> $entities */
            $entities = json_decode((string) $options['body'], true, flags: \JSON_THROW_ON_ERROR);
            array_push($this->upserted, ...$entities);

            return new MockResponse('', ['http_code' => 201]);
        });

        return new EntityReceiver(
            new EntityValidator($store),
            $store,
            new ContributionDataSets(['enter-maps' => ['title' => 'Enter maps', 'publisher' => 'Aarhus Kommune']]),
            new EntityFactory(),
            new NgsiLdBroker($broker, 'http://broker.example'),
            new MockClock('2026-12-15 10:00:00 UTC'),
            new NullLogger(),
            ['https://example.com/core.jsonld'],
        );
    }

    private function refusal(string $json): EntityNotReceivedException
    {
        try {
            $this->receiver()->receive($json, 'enter-maps');
        } catch (EntityNotReceivedException $exception) {
            return $exception;
        }

        $this->fail('The receiver did not refuse the post.');
    }

    /**
     * A post with metadataVersion v1 and a location, and the given fields.
     *
     * @param array<string, mixed> $fields
     */
    private static function json(array $fields): string
    {
        return json_encode(['metadataVersion' => 'v1', 'location' => ['type' => 'Point', 'coordinates' => [10.2, 56.1]], ...$fields], \JSON_THROW_ON_ERROR);
    }
}
