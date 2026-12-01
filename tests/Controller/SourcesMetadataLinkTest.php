<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\ModelMetadata\ModelLocator;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests the link to the metadata of the data model on each card of /sources.
 */
class SourcesMetadataLinkTest extends WebTestCase
{
    public function testEachCardLinksToTheMetadataOfItsModelVersion(): void
    {
        $client = static::createClient();
        $crawler = $client->request(Request::METHOD_GET, '/sources');

        $this->assertResponseIsSuccessful();
        $this->assertSame('ParkingSpot 0.1.0', $crawler->filter('#osm-handicap-parking-spot a[href="http://localhost/models/ParkingSpot/0.1.0.json"]')->text());
        $this->assertSame('PublicToilet 0.0.2', $crawler->filter('#merged-public-toilets a[href="http://localhost/models/PublicToilet/0.0.2.json"]')->text());
    }

    public function testACardWithoutMetadataSaysSo(): void
    {
        $client = static::createClient();
        static::getContainer()->set(ModelLocator::class, new ModelLocator([]));
        $crawler = $client->request(Request::METHOD_GET, '/sources');

        $this->assertStringContainsString('Ingen metadata for denne version', $crawler->filter('#osm-bench')->text());
        $this->assertCount(0, $crawler->filter('a[href*="/models/"]'));
    }
}
