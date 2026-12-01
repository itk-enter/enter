<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\ModelMetadata\MetadataStore;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests the model of each data set on /sources and on the page of each data
 * set: the version, the link to the documentation of the model, and the link
 * to the attributes on /models.
 */
class SourcesMetadataLinkTest extends WebTestCase
{
    private const string ATTRIBUTES = 'Attributter (JSON)';

    public function testEachCardShowsTheVersionAndLinksToTheAttributes(): void
    {
        $client = static::createClient();
        $crawler = $client->request(Request::METHOD_GET, '/sources');

        $this->assertResponseIsSuccessful();
        $this->assertSame(self::ATTRIBUTES, $crawler->filter('#osm-handicap-parking-spot a[href="'.self::url('ParkingSpot').'"]')->text());
        $this->assertStringContainsString('ParkingSpot 0.1.0', $crawler->filter('#osm-handicap-parking-spot')->text());
        $this->assertSame('Dokumentation', $crawler->filter('#osm-handicap-parking-spot a[href^="https://github.com/smart-data-models/"]')->text());
        $this->assertSame(self::ATTRIBUTES, $crawler->filter('#merged-public-toilets a[href="'.self::url('PublicToilet').'"]')->text());
    }

    public function testACardWithoutMetadataSaysSo(): void
    {
        $client = static::createClient();
        static::getContainer()->set(MetadataStore::class, new MetadataStore(sys_get_temp_dir().'/no-metadata-'.bin2hex(random_bytes(4)), new MockClock()));
        $crawler = $client->request(Request::METHOD_GET, '/sources');

        $this->assertStringContainsString('Ingen attributter for denne version', $crawler->filter('#osm-bench')->text());
        $this->assertCount(0, $crawler->filter('a[href*="/models/"]'));
    }

    public function testThePageOfASourceLinksToTheAttributes(): void
    {
        $client = static::createClient();
        $crawler = $client->request(Request::METHOD_GET, '/sources/osm-handicap-parking-spot');

        $this->assertResponseIsSuccessful();
        $this->assertSame(self::ATTRIBUTES, $crawler->filter('.page-meta a[href="'.self::url('ParkingSpot').'"]')->text());
    }

    public function testThePageOfAMergedDataSetLinksToTheAttributes(): void
    {
        $client = static::createClient();
        $crawler = $client->request(Request::METHOD_GET, '/sources/merged-public-toilets');

        $this->assertResponseIsSuccessful();
        $this->assertSame(self::ATTRIBUTES, $crawler->filter('.page-meta a[href="'.self::url('PublicToilet').'"]')->text());
    }

    /**
     * The URL of the metadata file of a model in models/unreleased.json.
     */
    private static function url(string $model): string
    {
        $index = json_decode((string) file_get_contents(\dirname(__DIR__, 2).'/models/unreleased.json'), true, flags: \JSON_THROW_ON_ERROR);

        return 'http://localhost/models/files/'.$index[$model];
    }
}
