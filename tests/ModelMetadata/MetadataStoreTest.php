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

    public function testItWritesTheFileOfAModelInTheFolderOfTheVersion(): void
    {
        $store = $this->store();
        $metadata = ['model' => 'Kiosk', 'url' => 'https://example.com/ø'];

        $this->assertTrue($store->write($metadata));

        $this->assertSame('v2', $store->version());
        $this->assertSame($metadata, $store->metadata('Kiosk'));
        $this->assertStringEqualsFile($this->directory.'/v2/Kiosk.json', "{\n    \"model\": \"Kiosk\",\n    \"url\": \"https://example.com/ø\"\n}\n");
    }

    public function testItTellsIfTheFileChanged(): void
    {
        $store = $this->store();
        $store->write(['model' => 'Kiosk', 'n' => 1]);

        $this->assertFalse($store->write(['model' => 'Kiosk', 'n' => 1]));
        $this->assertTrue($store->write(['model' => 'Kiosk', 'n' => 2]));
    }

    public function testItListsAndRemovesTheModelsOfTheVersionOnly(): void
    {
        $store = $this->store();
        $store->write(['model' => 'Stall']);
        $store->write(['model' => 'Kiosk']);
        new MetadataStore($this->directory, 'v1')->write(['model' => 'Booth']);

        $this->assertSame(['Kiosk', 'Stall'], $store->models());

        $store->remove('Stall');
        $store->remove('Stall');

        $this->assertSame(['Kiosk'], $store->models());
        $this->assertNull($store->metadata('Stall'));
        $this->assertSame(['Booth'], new MetadataStore($this->directory, 'v1')->models());
    }

    public function testItRefusesAVersionThatIsNotOfTheFormV1(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new MetadataStore($this->directory, '1.2.0');
    }

    public function testItRefusesAModelThatCanPointOutsideTheDirectory(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->store()->write(['model' => '../Kiosk']);
    }

    private function store(): MetadataStore
    {
        return new MetadataStore($this->directory, 'v2');
    }
}
