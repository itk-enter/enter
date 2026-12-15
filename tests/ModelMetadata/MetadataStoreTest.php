<?php

declare(strict_types=1);

namespace App\Tests\ModelMetadata;

use App\ModelMetadata\MetadataStore;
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

    public function testItWritesTheFileOfAModelInTheFolderOfAVersion(): void
    {
        $store = $this->store();
        $metadata = ['model' => 'Kiosk', 'url' => 'https://example.com/ø'];

        $this->assertTrue($store->write('v2', $metadata));

        $this->assertSame($metadata, $store->metadata('Kiosk', 'v2'));
        $this->assertSame($metadata, $store->metadata('Kiosk'));
        $this->assertStringEqualsFile($this->directory.'/v2/Kiosk.json', "{\n    \"model\": \"Kiosk\",\n    \"url\": \"https://example.com/ø\"\n}\n");
    }

    public function testItTellsIfTheFileChanged(): void
    {
        $store = $this->store();
        $store->write('v1', ['model' => 'Kiosk', 'n' => 1]);

        $this->assertFalse($store->write('v1', ['model' => 'Kiosk', 'n' => 1]));
        $this->assertTrue($store->write('v1', ['model' => 'Kiosk', 'n' => 2]));
    }

    public function testTheNewestVersionIsTheHighestNumber(): void
    {
        $store = $this->store();

        $this->assertNull($store->latest());
        $this->assertSame('v1', $store->next());
        $this->assertNull($store->metadata('Kiosk'));
        $this->assertSame([], $store->models());

        foreach (['v9', 'v10', 'v2'] as $version) {
            $store->write($version, ['model' => 'Kiosk']);
        }
        mkdir($this->directory.'/vnext');

        $this->assertSame(['v2', 'v9', 'v10'], $store->versions());
        $this->assertSame('v10', $store->latest());
        $this->assertSame('v11', $store->next());
    }

    public function testItListsAndRemovesTheModelsOfAVersionOnly(): void
    {
        $store = $this->store();
        $store->write('v2', ['model' => 'Stall']);
        $store->write('v2', ['model' => 'Kiosk']);
        $store->write('v1', ['model' => 'Booth']);
        $store->writeIndex('v2');

        $this->assertSame(['Kiosk', 'Stall'], $store->models());

        $store->remove('v2', 'Stall');
        $store->remove('v2', 'Stall');

        $this->assertSame(['Kiosk'], $store->models('v2'));
        $this->assertNull($store->metadata('Stall', 'v2'));
        $this->assertSame(['Booth'], $store->models('v1'));
    }

    public function testItRefusesAVersionThatIsNotOfTheFormV1(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->store()->write('1.2.0', ['model' => 'Kiosk']);
    }

    public function testItRefusesAModelThatCanPointOutsideTheDirectory(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->store()->write('v1', ['model' => '../Kiosk']);
    }

    private function store(): MetadataStore
    {
        return new MetadataStore($this->directory);
    }
}
