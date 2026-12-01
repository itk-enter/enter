<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\ModelMetadata\ModelLocator;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests the version of the data model and the URL of its metadata in the list
 * of data sets.
 */
class SourcesModelVersionTest extends WebTestCase
{
    public function testEachDataSetTellsTheVersionOfItsModel(): void
    {
        $client = static::createClient();
        $client->request(Request::METHOD_GET, '/sources.json');
        $dataSets = array_column(json_decode((string) $client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR), null, 'id');

        $this->assertSame('0.0.2', $dataSets['findtoilet-public-toilet']['model_version']);
        $this->assertSame('http://localhost/models/PublicToilet/0.0.2.json', $dataSets['findtoilet-public-toilet']['metadata_url']);
        $this->assertSame('0.0.2', $dataSets['merged-public-toilets']['model_version']);
        $this->assertSame('0.1.0', $dataSets['osm-handicap-parking-spot']['model_version']);
        $this->assertSame('http://localhost/models/ParkingSpot/0.1.0.json', $dataSets['osm-handicap-parking-spot']['metadata_url']);
    }

    public function testADataSetWithoutALocationOfItsModelHasNoVersion(): void
    {
        $client = static::createClient();
        static::getContainer()->set(ModelLocator::class, new ModelLocator([]));
        $client->request(Request::METHOD_GET, '/sources.json');
        $dataSets = array_column(json_decode((string) $client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR), null, 'id');

        $this->assertNull($dataSets['osm-bench']['model_version']);
        $this->assertNull($dataSets['osm-bench']['metadata_url']);
    }

    public function testOneDataSetTellsTheVersionOfItsModel(): void
    {
        $dataSet = static::getContainer()->get(\App\DataSetCatalog::class)->find('osm-bench');

        $this->assertNotNull($dataSet);
        $this->assertSame('0.0.1', $dataSet['model_version']);
        $this->assertSame('http://localhost/models/Bench/0.0.1.json', $dataSet['metadata_url']);
    }
}
