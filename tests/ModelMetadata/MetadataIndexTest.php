<?php

declare(strict_types=1);

namespace App\Tests\ModelMetadata;

use App\ModelMetadata\MetadataStore;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Tests index.json in each version: the type of each model, as the broker
 * gives it, and the file of the model.
 */
class MetadataIndexTest extends KernelTestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/model-metadata-index-'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
        parent::tearDown();
    }

    public function testTheIndexMapsTheTypeOfEachModelToItsFile(): void
    {
        $store = new MetadataStore($this->directory, 'v2');
        $store->write(['model' => 'Kiosk', 'type' => 'https://example.com/Kiosk', 'modelVersion' => '1.2.0']);

        $this->assertNull($store->readIndex());
        $this->assertTrue($store->writeIndex());
        $this->assertFalse($store->writeIndex());

        $this->assertSame(
            ['version' => 'v2', 'models' => ['https://example.com/Kiosk' => ['model' => 'Kiosk', 'path' => '/models/v2/Kiosk.json', 'modelVersion' => '1.2.0']]],
            $store->readIndex(),
        );
        $this->assertSame(['Kiosk'], $store->models());
    }

    public function testTheIndexInModelsFitsTheFilesOfTheVersion(): void
    {
        $store = static::getContainer()->get(MetadataStore::class);

        $this->assertSame($store->index(), $store->readIndex(), 'Run bin/console app:model:metadata.');
    }

    public function testEachModelInTheIndexHasItsTypeInItsFile(): void
    {
        $store = static::getContainer()->get(MetadataStore::class);

        foreach ($store->index()['models'] as $type => ['model' => $model]) {
            $this->assertSame($type, $store->metadata($model)['type'] ?? null);
        }
    }
}
