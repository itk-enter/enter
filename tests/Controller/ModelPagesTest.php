<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\ModelMetadata\MetadataStore;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests the pages of the metadata of the data models: the front page box, /models, /models/{version} and
 * /models/latest, and the links to them on /sources.
 */
class ModelPagesTest extends WebTestCase
{
    private ?string $directory = null;

    protected function tearDown(): void
    {
        if (null !== $this->directory) {
            new Filesystem()->remove($this->directory);
        }
        parent::tearDown();
    }

    public function testTheFrontPageLinksToTheModels(): void
    {
        $client = static::createClient();
        $crawler = $client->request(Request::METHOD_GET, '/');

        $this->assertSame('Datamodeller', $crawler->filter('a.link-box[href="/models"] .link-box-title')->text());
    }

    public function testTheListShowsEachVersionWithTheNewestFirst(): void
    {
        $client = $this->clientWithVersions();
        $crawler = $client->request(Request::METHOD_GET, '/models');

        $this->assertResponseIsSuccessful();
        $this->assertSame(['v2', 'v1'], $crawler->filter('tbody tr td:first-child a')->each(static fn ($link): string => $link->text()));
        $this->assertStringContainsString('Nyeste', $crawler->filter('tbody tr')->first()->text());
        $this->assertStringNotContainsString('Nyeste', $crawler->filter('tbody tr')->last()->text());
        $this->assertCount(1, $crawler->filter('a[href="/models/v1/index.json"]'));
        $this->assertSame(['2', '1'], $crawler->filter('tbody tr td.text-end')->each(static fn ($cell): string => $cell->text()));
    }

    public function testTheListSaysSoWithoutAVersion(): void
    {
        $client = static::createClient();
        static::getContainer()->set(MetadataStore::class, new MetadataStore($this->directory()));
        $crawler = $client->request(Request::METHOD_GET, '/models');

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Der er ingen version af metadataene.', $crawler->filter('body')->text());
        $this->assertCount(0, $crawler->filter('table'));
    }

    public function testThePageOfAVersionLinksToTheFileOfEachModel(): void
    {
        $client = static::createClient();
        $crawler = $client->request(Request::METHOD_GET, '/models/v1');

        $this->assertResponseIsSuccessful();
        $row = $crawler->filter('tbody tr')->reduce(static fn ($row): bool => str_contains($row->text(), 'Bench.json'));
        $this->assertStringContainsString('Bænke og bordbænkesæt', $row->text());
        $this->assertCount(1, $row->filter('a[href="/models/v1/Bench.json"]'));
        $this->assertStringContainsString('https://itk-enter.github.io/data-models/dataModel.PointOfInterest/Bench', $row->text());
    }

    public function testAnOldVersionLinksToTheNewestVersion(): void
    {
        $client = $this->clientWithVersions();
        $crawler = $client->request(Request::METHOD_GET, '/models/v1');

        $this->assertStringContainsString('Dette er en gammel version.', $crawler->filter('.page-intro')->text());
        $this->assertCount(1, $crawler->filter('.page-intro a[href="/models/v2"]'));
        $this->assertSame('Kiosk', $crawler->filter('tbody td:first-child code')->text());

        $crawler = $client->request(Request::METHOD_GET, '/models/v2');
        $this->assertStringContainsString('Dette er den nyeste version af metadataene.', $crawler->filter('.page-intro')->text());
    }

    public function testAVersionThatDoesNotExistIsNotFound(): void
    {
        $client = static::createClient();
        $client->request(Request::METHOD_GET, '/models/v999');

        $this->assertResponseStatusCodeSame(404);
    }

    public function testLatestSendsTheClientToTheNewestVersion(): void
    {
        $client = $this->clientWithVersions();
        $client->request(Request::METHOD_GET, '/models/latest');

        $this->assertResponseRedirects('/models/v2', 302);
        $this->assertResponseHeaderSame('Cache-Control', 'max-age=300, public');
    }

    public function testLatestIsNotFoundWithoutAVersion(): void
    {
        $client = static::createClient();
        static::getContainer()->set(MetadataStore::class, new MetadataStore($this->directory()));
        $client->request(Request::METHOD_GET, '/models/latest');

        $this->assertResponseStatusCodeSame(404);
    }

    public function testEachGroupOnSourcesLinksToTheNewestMetadataAndEachCardToItsVersion(): void
    {
        $client = static::createClient();
        $crawler = $client->request(Request::METHOD_GET, '/sources');
        $latest = static::getContainer()->get(MetadataStore::class)->latest();

        $this->assertCount(1, $crawler->filter('.source-group-title a.source-group-link[href$="/models/latest/Bench.json"]'));
        $this->assertSame('metadata '.$latest, $crawler->filter('#osm-bench a[href="/models/'.$latest.'"]')->text());
    }

    public function testAGroupWithoutMetadataHasNoLink(): void
    {
        $client = static::createClient();
        static::getContainer()->set(MetadataStore::class, new MetadataStore($this->directory()));
        $crawler = $client->request(Request::METHOD_GET, '/sources');

        $this->assertCount(0, $crawler->filter('a.source-group-link'));
    }

    /**
     * A client with two versions of the metadata: Kiosk in v1, and Kiosk and Stall in v2.
     */
    private function clientWithVersions(): KernelBrowser
    {
        $client = static::createClient();
        $client->disableReboot();
        $store = new MetadataStore($this->directory());
        $store->write('v1', ['model' => 'Kiosk', 'type' => 'https://example.com/Kiosk', 'modelVersion' => '0.0.1']);
        $store->write('v2', ['model' => 'Kiosk', 'type' => 'https://example.com/Kiosk', 'modelVersion' => '0.0.2']);
        $store->write('v2', ['model' => 'Stall', 'type' => 'https://example.com/Stall', 'modelVersion' => '0.0.1']);
        static::getContainer()->set(MetadataStore::class, $store);

        return $client;
    }

    private function directory(): string
    {
        return $this->directory ??= sys_get_temp_dir().'/model-pages-'.bin2hex(random_bytes(4));
    }
}
