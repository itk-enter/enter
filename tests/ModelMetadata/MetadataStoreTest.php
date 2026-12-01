<?php

declare(strict_types=1);

namespace App\Tests\ModelMetadata;

use App\ModelMetadata\MetadataStore;
use App\ModelMetadata\ModelLocation;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

class MetadataStoreTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/model-metadata-'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
    }

    public function testItWritesAndReadsTheMetadataOfAVersion(): void
    {
        $store = new MetadataStore($this->directory);

        $this->assertFalse($store->has('Bench', '0.0.1'));
        $this->assertNull($store->read('Bench', '0.0.1'));

        $store->write('Bench', '0.0.1', ['model' => 'Bench', 'url' => 'https://example.com/ø']);

        $this->assertTrue($store->has('Bench', '0.0.1'));
        $this->assertSame(['model' => 'Bench', 'url' => 'https://example.com/ø'], $store->read('Bench', '0.0.1'));
        $this->assertStringEqualsFile($this->directory.'/Bench/0.0.1.json', "{\n    \"model\": \"Bench\",\n    \"url\": \"https://example.com/ø\"\n}\n");
    }

    public function testItListsTheVersionsOfEachModelTheNewestFirst(): void
    {
        $store = new MetadataStore($this->directory);
        foreach (['0.0.2', '0.0.10', '0.0.1'] as $version) {
            $store->write('PublicToilet', $version, []);
        }
        $store->write('Bench', '0.0.1', []);

        $this->assertSame(['Bench' => ['0.0.1'], 'PublicToilet' => ['0.0.10', '0.0.2', '0.0.1']], $store->all());
    }

    public function testItFindsTheVersionOfTheFileFromALocation(): void
    {
        $store = new MetadataStore($this->directory);
        $source = ['repository' => 'example/data-models', 'path' => 'Bench', 'ref' => 'Bench/v0.0.2'];
        $store->write('Bench', '0.0.1', ['source' => [...$source, 'ref' => 'Bench/v0.0.1']]);
        $store->write('Bench', '0.0.2', ['source' => $source]);

        $this->assertSame('0.0.2', $store->versionAt(new ModelLocation('Bench', 'example/data-models', 'Bench', 'Bench/v0.0.2')));
        $this->assertNull($store->versionAt(new ModelLocation('Bench', 'other/data-models', 'Bench', 'Bench/v0.0.2')));
        $this->assertNull($store->versionAt(new ModelLocation('Other', 'example/data-models', 'Bench', 'Bench/v0.0.2')));
    }

    public function testItRefusesANameThatCanPointOutsideTheDirectory(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new MetadataStore($this->directory)->read('../Bench', '0.0.1');
    }
}
