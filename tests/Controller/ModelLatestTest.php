<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\ModelMetadata\MetadataStore;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests /models/latest/{model}.json, which sends the client to the file of the
 * model in the newest version of the metadata.
 */
class ModelLatestTest extends WebTestCase
{
    public function testItSendsTheClientToTheNewestVersion(): void
    {
        $client = static::createClient();
        $client->request(Request::METHOD_GET, '/models/latest/Bench.json');

        $latest = static::getContainer()->get(MetadataStore::class)->latest();
        $this->assertNotNull($latest);
        $this->assertResponseRedirects(\sprintf('/models/%s/Bench.json', $latest), 302);
        $this->assertResponseHeaderSame('Cache-Control', 'max-age=300, public');
    }

    public function testAModelThatTheNewestVersionDoesNotHaveIsNotFound(): void
    {
        $client = static::createClient();
        $client->request(Request::METHOD_GET, '/models/latest/Kiosk.json');

        $this->assertResponseStatusCodeSame(404);
    }

    public function testNothingIsFoundWithoutAVersion(): void
    {
        $client = static::createClient();
        static::getContainer()->set(MetadataStore::class, new MetadataStore(sys_get_temp_dir().'/no-metadata-'.bin2hex(random_bytes(4))));
        $client->request(Request::METHOD_GET, '/models/latest/Bench.json');

        $this->assertResponseStatusCodeSame(404);
    }
}
