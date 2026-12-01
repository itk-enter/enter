<?php

declare(strict_types=1);

namespace App\Tests\ModelMetadata;

use App\ModelMetadata\MetadataStore;
use App\ModelMetadata\ModelLocation;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Filesystem\Filesystem;

class MetadataStoreTest extends TestCase
{
    private string $directory;

    private MockClock $clock;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/model-metadata-'.bin2hex(random_bytes(4));
        $this->clock = new MockClock('2026-12-01 23:30', 'Europe/Copenhagen');
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
    }

    public function testItNamesAFileByTheModelTheDateInUtcAndTheHash(): void
    {
        $store = $this->store();
        $metadata = ['model' => 'Kiosk', 'url' => 'https://example.com/ø'];

        $name = $store->publish($metadata);

        $this->assertSame('Kiosk-2026-12-01_'.MetadataStore::hashOf($metadata).'.json', $name);
        $this->assertSame($metadata, $store->file($name));
        $this->assertStringEqualsFile($this->directory.'/files/'.$name, "{\n    \"model\": \"Kiosk\",\n    \"url\": \"https://example.com/ø\"\n}\n");
    }

    public function testItKeepsTheFirstFileOfTheSameContent(): void
    {
        $store = $this->store();
        $first = $store->publish(['model' => 'Kiosk', 'n' => 1]);

        $this->clock->modify('+3 days');

        $this->assertSame($first, $store->publish(['model' => 'Kiosk', 'n' => 1]));
        $this->assertStringStartsWith('Kiosk-2026-12-04_', $store->publish(['model' => 'Kiosk', 'n' => 2]));
    }

    public function testItWritesAndReadsAnIndexAndTheMetadataOfAModel(): void
    {
        $store = $this->store();
        $name = $store->publish(['model' => 'Kiosk']);

        $this->assertSame([], $store->index(MetadataStore::UNRELEASED));
        $this->assertNull($store->metadata('Kiosk'));

        $store->writeIndex('releases/1.2.0', ['Stall' => 'Stall-2026-01-01_00000000.json', 'Kiosk' => $name]);

        $this->assertSame(['Kiosk', 'Stall'], array_keys($store->index('releases/1.2.0')));
        $this->assertSame(['model' => 'Kiosk'], $store->metadata('Kiosk', 'releases/1.2.0'));
        $this->assertNull($store->file('Stall-2026-01-01_00000000.json'));
    }

    public function testItRemovesTheFilesThatNoIndexHas(): void
    {
        $store = $this->store();
        $released = $store->publish(['model' => 'Kiosk', 'n' => 1]);
        $latest = $store->publish(['model' => 'Kiosk', 'n' => 2]);
        $unreleased = $store->publish(['model' => 'Kiosk', 'n' => 3]);
        $old = $store->publish(['model' => 'Kiosk', 'n' => 4]);
        $store->writeIndex('releases/1.0.0', ['Kiosk' => $released]);
        $store->writeIndex('latest', ['Kiosk' => $latest]);
        $store->writeIndex(MetadataStore::UNRELEASED, ['Kiosk' => $unreleased]);

        $this->assertSame([$old], $store->prune());
        $this->assertNull($store->file($old));
        $this->assertNotNull($store->file($released));
        $this->assertSame([], $store->prune());
    }

    public function testItKeepsTheFetchedSourceOfAModelAtARef(): void
    {
        $store = $this->store();
        $location = new ModelLocation('Kiosk', 'Kiosk/v1.2.3', 'https://e.example/c', 'https://e.example/s', 'https://e.example/m');

        $this->assertNull($store->source($location));

        $store->writeSource($location, ['version' => '1.2.3']);

        $this->assertSame(['version' => '1.2.3'], $store->source($location));
        $this->assertFileExists($this->directory.'/sources/Kiosk@Kiosk-v1.2.3.json');
    }

    public function testItRefusesANameThatCanPointOutsideTheDirectory(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->store()->file('../Kiosk-2026-12-01_00000000.json');
    }

    public function testItRefusesAnIndexThatIsNotAnIndex(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->store()->index('../secrets');
    }

    public function testItRefusesAModelThatCanPointOutsideTheDirectory(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->store()->publish(['model' => '../Kiosk']);
    }

    private function store(): MetadataStore
    {
        return new MetadataStore($this->directory, $this->clock);
    }
}
