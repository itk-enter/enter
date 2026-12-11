<?php

declare(strict_types=1);

namespace App\Tests\Conflation\Io;

use App\Broker\NgsiLdBroker;
use App\Conflation\Augmentation\AbstractAugmentation;
use App\Conflation\Conflation;
use App\Conflation\ConflationManager;
use App\Conflation\Data\Cluster;
use App\Conflation\Data\Record;
use App\Conflation\Io\ConflationFetcher;
use App\Conflation\MergeByLocation\OneToOneClosestFirst;
use App\Conflation\Pipeline\ConflictResolver;
use App\Merge\PublicToiletConflation;
use App\Source\FindToilet\PublicToilet as FindToiletPublicToilet;
use App\Source\Osm\Bench;
use App\Source\Osm\PublicToilet as OsmPublicToilet;
use App\Source\SourceInterface;
use App\SourceManager;
use App\Test\Merge\TestPublicToiletConflation;
use App\Test\Source\Osm\TestPublicToilet;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class ConflationFetcherTest extends TestCase
{
    /**
     * The queries the broker got: the type and the q of each.
     *
     * @var list<array{type: string, q: string}>
     */
    private array $asked = [];

    /**
     * A fetcher over two toilet sources, a test toilet source and a bench
     * source, with the published and the test toilet merge. It reads from a
     * broker that answers with the given features for each type. As the
     * broker does, it leaves out the features of each data set that the
     * query names with sourceId!="…".
     *
     * @param array<string, list<array<string, mixed>>> $features by type
     */
    private function fetcher(array $features): ConflationFetcher
    {
        $client = new MockHttpClient(function (string $method, string $url) use ($features): MockResponse {
            parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
            $type = (string) $query['type'];
            $q = (string) ($query['q'] ?? '');
            $this->asked[] = ['type' => $type, 'q' => $q];
            preg_match_all('/sourceId!="([^"]+)"/', $q, $matches);
            $found = array_values(array_filter(
                $features[$type] ?? [],
                static fn (array $feature): bool => !\in_array($feature['properties']['sourceId'] ?? null, $matches[1], true),
            ));

            return new MockResponse(json_encode(['type' => 'FeatureCollection', 'features' => $found], \JSON_THROW_ON_ERROR));
        });

        /** @var list<SourceInterface> $sources */
        $sources = [new OsmPublicToilet(), new FindToiletPublicToilet(), new TestPublicToilet(), new Bench()];

        return new ConflationFetcher(
            new SourceManager($sources),
            new NgsiLdBroker($client, 'http://broker.example'),
            new NullLogger(),
            new ConflationManager([new PublicToiletConflation(), new TestPublicToiletConflation()]),
        );
    }

    /**
     * A feature of the data set $sourceId. A sourceId in $properties wins.
     *
     * @param array<string, mixed> $properties
     * @param array<string, mixed> $geometry
     *
     * @return array<string, mixed>
     */
    private static function feature(string $id, array $properties, array $geometry = ['type' => 'Point', 'coordinates' => [10.21, 56.15]], string $sourceId = 'osm-public-toilet'): array
    {
        return ['id' => $id, 'type' => 'Feature', 'geometry' => $geometry, 'properties' => ['sourceId' => $sourceId, ...$properties]];
    }

    /**
     * The toilets in the broker: two published data sets, one test data set,
     * a data set that is not a source, and the result of the published merge.
     *
     * @return array<string, list<array<string, mixed>>> by type
     */
    private static function toilets(): array
    {
        return ['PublicToilet' => [
            self::feature('urn:osm-2', ['name' => 'Park toilet']),
            self::feature('urn:findtoilet-1', ['name' => 'Parktoilet'], sourceId: 'findtoilet-public-toilet'),
            self::feature('urn:test-1', [], sourceId: 'test:osm-public-toilet'),
            self::feature('urn:contrib-1', ['name' => 'Toilet at the lake'], sourceId: 'contrib-parkapp-public-toilet'),
            self::feature('urn:merged-1', ['name' => 'Park toilet'], sourceId: 'merged-public-toilets'),
        ]];
    }

    /**
     * @param list<Record> $records
     *
     * @return list<string>
     */
    private static function ids(array $records): array
    {
        return array_map(static fn (Record $record): string => $record->id, $records);
    }

    private static function conflation(string $id = 'merged-public-toilets'): Conflation
    {
        return new Conflation(
            id: $id,
            title: 'Merged toilets',
            description: 'Toilets merged from several data sets.',
            resultModel: 'PublicToilet',
            defining: ['PublicToilet'],
            mergeByLocation: new OneToOneClosestFirst(radius: 10.0),
        );
    }

    public function testItReadsEveryDataSetOfTheMergesModels(): void
    {
        $records = $this->fetcher(self::toilets())->fetch(self::conflation());

        // Ordered by data set, then id. The data set comes from the entity.
        $this->assertSame(['urn:contrib-1', 'urn:findtoilet-1', 'urn:osm-2'], self::ids($records));
        $this->assertSame(['contrib-parkapp-public-toilet', 'findtoilet-public-toilet', 'osm-public-toilet'], array_map(static fn (Record $record): string => $record->sourceId, $records));
        $this->assertSame('PublicToilet', $records[0]->model);
        $this->assertSame([10.21, 56.15], [$records[0]->longitude, $records[0]->latitude]);

        // One query for the one model. The bench data set is not read.
        $this->assertSame(['PublicToilet'], array_column($this->asked, 'type'));
    }

    public function testItLeavesOutTheResultsOfTheMerges(): void
    {
        $records = $this->fetcher(self::toilets())->fetch(self::conflation());

        $this->assertSame('sourceId!="merged-public-toilets";sourceId!="test:merged-public-toilets"', $this->asked[0]['q']);
        $this->assertNotContains('urn:merged-1', self::ids($records));
    }

    public function testATestMergeReadsOnlyTestDataSets(): void
    {
        $records = $this->fetcher(self::toilets())->fetch(self::conflation('test:merged-public-toilets'));

        $this->assertSame(['urn:test-1'], self::ids($records));
    }

    public function testAnEntityWithoutASourceIdIsLeftOut(): void
    {
        $records = $this->fetcher(['PublicToilet' => [
            ['id' => 'urn:unknown-1', 'type' => 'Feature', 'geometry' => ['type' => 'Point', 'coordinates' => [10.21, 56.15]], 'properties' => ['name' => 'Toilet']],
        ]])->fetch(self::conflation());

        $this->assertSame([], $records);
    }

    public function testItLeavesOutWhatDescribesTheDataSetRatherThanTheThing(): void
    {
        $records = $this->fetcher([
            'PublicToilet' => [self::feature('urn:osm-2', [
                'type' => 'PublicToilet',
                'location' => ['type' => 'Point', 'coordinates' => [10.21, 56.15]],
                'sourceId' => 'osm-public-toilet',
                'source' => 'https://overpass-api.de/api/interpreter',
                'additionalInformation' => ['check_date' => '2025-06-01'],
                'name' => 'Park toilet',
                'fee' => false,
                'wheelchairAccessible' => null,
            ])],
        ])->fetch(self::conflation());

        $this->assertSame(['name' => 'Park toilet', 'fee' => false, 'additionalInformation.check_date' => '2025-06-01'], $records[0]->attributes);
    }

    public function testEachKeyOfAdditionalInformationIsSettledOnItsOwn(): void
    {
        $records = $this->fetcher([
            'PublicToilet' => [
                self::feature('urn:osm-2', ['additionalInformation' => ['check_date' => '2025-06-01', 'operator' => 'Aarhus Kommune']]),
                self::feature('urn:findtoilet-1', ['additionalInformation' => ['operator' => 'Aarhus Kommune', 'manned' => 'no']], sourceId: 'findtoilet-public-toilet'),
            ],
        ])->fetch(self::conflation());

        $entity = new ConflictResolver([])->resolve(new Cluster($records));

        // The data sets agree on the operator, and each states a key the
        // other does not, so nothing is in conflict.
        $this->assertSame([
            'additionalInformation.check_date' => '2025-06-01',
            'additionalInformation.manned' => 'no',
            'additionalInformation.operator' => 'Aarhus Kommune',
        ], $entity->attributes);
        $this->assertSame([], $entity->conflicts);
    }

    public function testAdditionalInformationThatIsNotKeyedIsKeptWhole(): void
    {
        $records = $this->fetcher([
            'PublicToilet' => [self::feature('urn:osm-2', ['additionalInformation' => ['first', 'second']])],
        ])->fetch(self::conflation());

        $this->assertSame(['additionalInformation' => ['first', 'second']], $records[0]->attributes);
    }

    public function testAnAreaKeepsItsShape(): void
    {
        $area = ['type' => 'Polygon', 'coordinates' => [[[10.21, 56.15], [10.214, 56.15], [10.214, 56.152], [10.21, 56.152], [10.21, 56.15]]]];

        $records = $this->fetcher(['PublicToilet' => [self::feature('urn:osm-way-3', [], $area)]])->fetch(self::conflation());

        $this->assertSame($area, $records[0]->geometry);
    }

    public function testAnEntityWithoutAGeometryIsLeftOut(): void
    {
        $records = $this->fetcher([
            'PublicToilet' => [['id' => 'urn:osm-4', 'type' => 'Feature', 'geometry' => null, 'properties' => ['sourceId' => 'osm-public-toilet']]],
        ])->fetch(self::conflation());

        $this->assertSame([], $records);
    }

    public function testItReadsTheAugmentingModelsToo(): void
    {
        $conflation = new Conflation(
            id: 'merged-public-toilets',
            title: 'Merged toilets',
            description: 'Toilets merged from several data sets.',
            resultModel: 'PublicToilet',
            defining: ['PublicToilet'],
            mergeByLocation: new OneToOneClosestFirst(radius: 10.0),
            augmenting: ['Bench' => ['material']],
            augmentation: new class(10.0) extends AbstractAugmentation {
                public function augment(array $entities, array $records, array $attributesByModel): array
                {
                    return [];
                }
            },
        );

        $fetcher = $this->fetcher([]);
        $dataSets = $fetcher->dataSets($conflation);

        $this->assertSame(
            ['findtoilet-public-toilet', 'osm-bench', 'osm-public-toilet'],
            array_map(static fn (SourceInterface $source): string => $source->definition->id, $dataSets),
        );

        $fetcher->fetch($conflation);
        $this->assertSame(['PublicToilet', 'Bench'], array_column($this->asked, 'type'));
    }

    public function testAModelThatModelContextDoesNotHaveIsAnError(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Merge merged-kiosks reads model Kiosk, but ModelContext does not have it.');

        $this->fetcher([])->fetch(new Conflation(
            id: 'merged-kiosks',
            title: 'Merged kiosks',
            description: 'Kiosks merged from several data sets.',
            resultModel: 'Kiosk',
            defining: ['Kiosk'],
            mergeByLocation: new OneToOneClosestFirst(radius: 10.0),
        ));
    }
}
