<?php

declare(strict_types=1);

namespace App\Tests\Contribution;

use App\Broker\NgsiLdBroker;
use App\Conflation\Conflation;
use App\Conflation\ConflationManager;
use App\Conflation\Io\ConflationFetcher;
use App\Conflation\Io\MergedDataSetFactory;
use App\Conflation\MergeByLocation\OneToOneClosestFirst;
use App\Contribution\ContributionDataSets;
use App\Source\Osm\PublicToilet as OsmPublicToilet;
use App\SourceManager;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests the data sets of the clients on /sources, in /sources.json and in the
 * inputs of the merges, with the client of APP_CONTRIBUTION_CLIENTS in .env.test.
 */
class ContributionsOnSourcesTest extends WebTestCase
{
    private const string ODBL = 'https://opendatacommons.org/licenses/odbl/1-0/';

    public function testEachDataSetOfAClientHasACardOnSources(): void
    {
        $client = static::createClient();
        $crawler = $client->request(Request::METHOD_GET, '/sources');

        $this->assertResponseIsSuccessful();
        $card = $crawler->filter('[id="contrib:enter-maps:Bench"]');
        $this->assertCount(1, $card);
        $this->assertStringContainsString('Enter maps', $card->text());
        $this->assertStringContainsString('Indsender data gennem API\'et', $card->text());
        $this->assertCount(1, $card->filter('a[href*="sourceId%3D%3D%22contrib:enter-maps:Bench%22"]'));
        $this->assertCount(1, $crawler->filter('[id="contrib:enter-maps:PublicToilet"]'));
    }

    public function testAClientHasADataSetForEachModel(): void
    {
        $client = static::createClient();
        $crawler = $client->request(Request::METHOD_GET, '/sources');

        foreach (['Bench', 'OffStreetParking', 'OnStreetParking', 'ParkingSpot', 'PublicToilet'] as $model) {
            $this->assertCount(1, $crawler->filter('[id="contrib:enter-maps:'.$model.'"]'), $model);
        }
    }

    public function testAClientHasADataSetForEachModel(): void
    {
        $client = static::createClient();
        $crawler = $client->request(Request::METHOD_GET, '/sources');

        foreach (['bench', 'off-street-parking', 'on-street-parking', 'parking-spot', 'public-toilet'] as $model) {
            $this->assertCount(1, $crawler->filter('#contrib-enter-maps-'.$model), $model);
        }
    }

    public function testAClientHasADataSetForEachModel(): void
    {
        $client = static::createClient();
        $crawler = $client->request(Request::METHOD_GET, '/sources');

        foreach (['bench', 'off-street-parking', 'on-street-parking', 'parking-spot', 'public-toilet'] as $model) {
            $this->assertCount(1, $crawler->filter('#contrib-enter-maps-'.$model), $model);
        }
    }

    public function testEachDataSetOfAClientIsInSourcesJsonBeforeTheMerges(): void
    {
        $client = static::createClient();
        $client->request(Request::METHOD_GET, '/sources.json');
        /** @var list<array<string, mixed>> $items */
        $items = json_decode((string) $client->getResponse()->getContent(), true);
        $ids = array_column($items, 'id');
        $dataSets = array_column($items, null, 'id');

        $toilets = $dataSets['contrib-enter-maps-public-toilet'] ?? null;
        $this->assertNotNull($toilets);
        $this->assertSame(['client' => 'enter-maps'], $toilets['contribution']);
        $this->assertSame(['id' => 'contrib-enter-maps', 'title' => 'Enter maps'], $toilets['dataset']);
        $this->assertStringEndsWith('q=sourceId=="contrib-enter-maps-public-toilet"', urldecode((string) $toilets['entities_url']));
        $this->assertSame('0.0.2', $toilets['model_version']);
        $this->assertLessThan(array_search('merged-public-toilets', $ids, true), array_search('contrib-enter-maps-public-toilet', $ids, true));
    }

    public function testAMergeHasTheDataSetsOfItsModelsAsInputsButATestMergeDoesNot(): void
    {
        $client = static::createClient();
        $client->request(Request::METHOD_GET, '/sources.json');
        /** @var list<array<string, mixed>> $items */
        $items = json_decode((string) $client->getResponse()->getContent(), true);
        $dataSets = array_column($items, null, 'id');

        $this->assertContains('contrib:enter-maps:PublicToilet', $dataSets['merged-public-toilets']['inputs'] ?? []);
        $this->assertNotContains('contrib:enter-maps:Bench', $dataSets['merged-public-toilets']['inputs'] ?? []);
        $this->assertNotContains('contrib:enter-maps:PublicToilet', $dataSets['test:merged-public-toilets']['inputs'] ?? []);
    }

    public function testTheLicenceOfAClientCountsForTheLicenceOfAMerge(): void
    {
        $this->assertSame(self::ODBL, self::factory(self::ODBL)->create(self::conflation())->licence);
        $this->assertNull(self::factory('https://creativecommons.org/publicdomain/zero/1.0/')->create(self::conflation())->licence);
        $this->assertSame(
            ['osm-public-toilet', 'contrib:park-app:PublicToilet'],
            self::factory(self::ODBL)->create(self::conflation())->inputs,
        );
    }

    /**
     * A factory with the OSM toilets, which have the ODbL, and one client with
     * the given licence.
     */
    private static function factory(string $licence): MergedDataSetFactory
    {
        $fetcher = new ConflationFetcher(new SourceManager([new OsmPublicToilet()]), new NgsiLdBroker(new MockHttpClient(), 'http://broker.example'), new NullLogger(), new ConflationManager([]));

        return new MergedDataSetFactory($fetcher, new ContributionDataSets([
            'park-app' => ['title' => 'Park app', 'publisher' => 'Some municipality', 'licence' => $licence],
        ]));
    }

    private static function conflation(): Conflation
    {
        return new Conflation(
            id: 'merged-public-toilets',
            title: 'Merged toilets',
            description: 'Toilets merged from several data sets.',
            resultModel: 'PublicToilet',
            defining: ['PublicToilet'],
            mergeByLocation: new OneToOneClosestFirst(radius: 10.0),
        );
    }
}
