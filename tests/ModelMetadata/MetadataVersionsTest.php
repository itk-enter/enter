<?php

declare(strict_types=1);

namespace App\Tests\ModelMetadata;

use App\ModelMetadata\MetadataBuilder;
use App\ModelMetadata\MetadataStore;
use App\ModelMetadata\ModelLocator;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Tests models/index.json: each version, with the path of its index.
 */
class MetadataVersionsTest extends KernelTestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/model-metadata-versions-'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
        parent::tearDown();
    }

    public function testItListsEachVersionInTheOrderOfTheNumber(): void
    {
        foreach (['v10', 'v2', 'v1'] as $version) {
            new MetadataStore($this->directory, $version)->write(['model' => 'Kiosk']);
        }
        mkdir($this->directory.'/vnext');
        $store = new MetadataStore($this->directory, 'v10');

        $this->assertNull($store->readVersions());
        $this->assertTrue($store->writeVersions());
        $this->assertFalse($store->writeVersions());

        $this->assertSame(
            ['versions' => ['v1' => '/models/v1/index.json', 'v2' => '/models/v2/index.json', 'v10' => '/models/v10/index.json']],
            $store->readVersions(),
        );
    }

    public function testTheCheckFailsIfTheListIsNotUpToDate(): void
    {
        $store = new MetadataStore($this->directory, 'v1');
        $store->write(['model' => 'Kiosk']);
        static::getContainer()->set(MetadataStore::class, $store);
        static::getContainer()->set(ModelLocator::class, new ModelLocator([]));

        $this->assertContains(
            'The list of the versions in models/index.json is not up to date. Run bin/console app:model:metadata.',
            static::getContainer()->get(MetadataBuilder::class)->check(),
        );
    }

    public function testTheListInModelsFitsTheFolders(): void
    {
        $store = static::getContainer()->get(MetadataStore::class);

        $this->assertSame($store->versions(), $store->readVersions(), 'Run bin/console app:model:metadata.');
        $this->assertArrayHasKey($store->version(), $store->versions()['versions']);
    }
}
