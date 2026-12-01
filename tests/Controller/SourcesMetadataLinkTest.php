<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\ModelMetadata\ModelLocator;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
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
        $this->assertSame(self::ATTRIBUTES, $crawler->filter('#osm-handicap-parking-spot a[href="http://localhost/models/ParkingSpot/0.1.0.json"]')->text());
        $this->assertStringContainsString('ParkingSpot 0.1.0', $crawler->filter('#osm-handicap-parking-spot')->text());
        $this->assertSame('Dokumentation', $crawler->filter('#osm-handicap-parking-spot a[href^="https://github.com/smart-data-models/"]')->text());
        $this->assertSame(self::ATTRIBUTES, $crawler->filter('#merged-public-toilets a[href="http://localhost/models/PublicToilet/0.0.2.json"]')->text());
    }

    public function testACardWithoutMetadataSaysSo(): void
    {
        $client = static::createClient();
        static::getContainer()->set(ModelLocator::class, new ModelLocator([]));
        $crawler = $client->request(Request::METHOD_GET, '/sources');

        $this->assertStringContainsString('Ingen attributter for denne version', $crawler->filter('#osm-bench')->text());
        $this->assertCount(0, $crawler->filter('a[href*="/models/"]'));
    }

    public function testThePageOfASourceLinksToTheAttributes(): void
    {
        $client = static::createClient();
        $crawler = $client->request(Request::METHOD_GET, '/sources/osm-handicap-parking-spot');

        $this->assertResponseIsSuccessful();
        $this->assertSame(self::ATTRIBUTES, $crawler->filter('.page-meta a[href="http://localhost/models/ParkingSpot/0.1.0.json"]')->text());
    }

    public function testThePageOfAMergedDataSetLinksToTheAttributes(): void
    {
        $client = static::createClient();
        $crawler = $client->request(Request::METHOD_GET, '/sources/merged-public-toilets');

        $this->assertResponseIsSuccessful();
        $this->assertSame(self::ATTRIBUTES, $crawler->filter('.page-meta a[href="http://localhost/models/PublicToilet/0.0.2.json"]')->text());
    }
}
