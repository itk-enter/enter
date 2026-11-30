<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\ModelMetadata\MetadataOverrides;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests the metadata of the data models in /models, with the files in models/.
 */
class ModelControllerTest extends WebTestCase
{
    public function testItListsTheModelsWithTheirVersions(): void
    {
        $models = array_column($this->json(static::createClient(), '/models.json'), null, 'model');

        $this->assertSame('0.0.2', $models['PublicToilet']['current']);
        $this->assertSame(['0.0.2', '0.0.1'], array_column($models['PublicToilet']['versions'], 'version'));
        $this->assertSame('http://localhost/models/PublicToilet/0.0.1.json', $models['PublicToilet']['versions'][1]['url']);
        $this->assertSame('http://localhost/models/Bench.json', $models['Bench']['url']);
    }

    public function testTheModelGoesToItsCurrentVersion(): void
    {
        $client = static::createClient();
        $client->request(Request::METHOD_GET, '/models/PublicToilet.json');

        $this->assertResponseRedirects('http://localhost/models/PublicToilet/0.0.2.json');
    }

    public function testItGivesTheMetadataOfAVersion(): void
    {
        $metadata = $this->json(static::createClient(), '/models/PublicToilet/0.0.2.json');

        $this->assertSame('PublicToilet', $metadata['model']);
        $this->assertSame([], $metadata['omitted']);
        $this->assertSame(['public', 'customers', 'permissive'], $metadata['attributes']['accessType']['enum']);
        $this->assertSame('enter', $metadata['attributes']['sourceId']['origin']);
    }

    public function testARecipientCanKeepTheMetadataUntilItChanges(): void
    {
        $client = static::createClient();
        $client->request(Request::METHOD_GET, '/models/Bench/0.0.1.json');
        $etag = (string) $client->getResponse()->headers->get('ETag');

        $this->assertNotSame('', $etag);
        $this->assertResponseHeaderSame('Cache-Control', 'max-age=3600, public');

        $client->request(Request::METHOD_GET, '/models/Bench/0.0.1.json', server: ['HTTP_IF_NONE_MATCH' => $etag]);
        $this->assertResponseStatusCodeSame(304);
    }

    public function testTheConfigChangesTheMetadata(): void
    {
        $client = static::createClient();
        static::getContainer()->set(MetadataOverrides::class, new MetadataOverrides([
            'PublicToilet@0.0.2' => ['omit' => ['dumpPoint'], 'attributes' => ['accessType' => ['enum' => ['public']]]],
        ]));

        $metadata = $this->json($client, '/models/PublicToilet/0.0.2.json');

        $this->assertSame(['dumpPoint'], $metadata['omitted']);
        $this->assertArrayNotHasKey('dumpPoint', $metadata['attributes']);
        $this->assertSame(['public'], $metadata['attributes']['accessType']['enum']);
    }

    public function testAnUnknownModelOrVersionIsNotFound(): void
    {
        $client = static::createClient();

        foreach (['/models/NoSuchModel.json', '/models/NoSuchModel/0.0.1.json', '/models/PublicToilet/9.9.9.json'] as $path) {
            $client->request(Request::METHOD_GET, $path);
            $this->assertResponseStatusCodeSame(404, $path);
        }
    }

    /**
     * @return array<mixed>
     */
    private function json(KernelBrowser $client, string $path): array
    {
        $client->request(Request::METHOD_GET, $path);
        $this->assertResponseIsSuccessful();

        return json_decode((string) $client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }
}
