<?php

declare(strict_types=1);

namespace App\Tests\ModelMetadata;

use App\ModelMetadata\MetadataBuilder;
use App\ModelMetadata\MetadataStore;
use App\ModelMetadata\ModelLocator;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Tests models/index.json: the index of the newest version, and each version
 * with the path of its index.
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
        $store = new MetadataStore($this->directory);
        $this->assertSame(['latest' => null, 'versions' => []], $store->listing());

        foreach (['v10', 'v2', 'v1'] as $version) {
            $store->write($version, ['model' => 'Kiosk']);
        }
        mkdir($this->directory.'/vnext');

        $this->assertNull($store->readListing());
        $this->assertTrue($store->writeListing());
        $this->assertFalse($store->writeListing());

        $this->assertSame(
            ['latest' => '/models/v10/index.json', 'versions' => ['v1' => '/models/v1/index.json', 'v2' => '/models/v2/index.json', 'v10' => '/models/v10/index.json']],
            $store->readListing(),
        );
    }

    public function testTheCheckFailsIfTheListIsNotUpToDate(): void
    {
        $store = new MetadataStore($this->directory);
        static::getContainer()->set(MetadataStore::class, $store);
        static::getContainer()->set(ModelLocator::class, new ModelLocator([]));
        $builder = static::getContainer()->get(MetadataBuilder::class);

        $this->assertSame(['models/ has no version. Run bin/console app:model:metadata.'], $builder->check());

        $store->write('v1', ['model' => 'Kiosk']);

        $this->assertSame([
            'v1 has Kiosk, but ModelContext does not. Run bin/console app:model:metadata.',
            'The index of v1 is not up to date. Run bin/console app:model:metadata.',
            'The list of the versions in models/index.json is not up to date. Run bin/console app:model:metadata.',
        ], $builder->check());
    }

    public function testTheListInModelsFitsTheFolders(): void
    {
        $store = static::getContainer()->get(MetadataStore::class);

        $this->assertSame($store->listing(), $store->readListing(), 'Run bin/console app:model:metadata.');
        $this->assertNotNull($store->latest());
    }
}
