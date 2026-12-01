<?php

declare(strict_types=1);

namespace App\Tests\ModelMetadata;

use App\ModelMetadata\MetadataGenerator;
use App\ModelMetadata\MetadataOverrides;
use App\ModelMetadata\MetadataStore;
use App\ModelMetadata\ModelUsage;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Checks the files in models/ without the network. The command
 * app:model:metadata --check also compares the files with the repositories of
 * the models.
 */
class MetadataFilesTest extends KernelTestCase
{
    public function testEachDataSetHasALocationOfItsModel(): void
    {
        foreach (static::getContainer()->get(ModelUsage::class)->dataSets() as $id => ['problem' => $problem]) {
            $this->assertNull($problem, \sprintf('%s: %s', $id, $problem));
        }
    }

    public function testEachLocationThatADataSetUsesHasAFile(): void
    {
        $store = static::getContainer()->get(MetadataStore::class);

        foreach (static::getContainer()->get(ModelUsage::class)->locations() as $key => ['location' => $location, 'dataSets' => $dataSets]) {
            $this->assertNotNull($store->versionAt($location), \sprintf('%s has no file in models/, but %s use it. Run bin/console app:model:metadata.', $key, implode(', ', $dataSets)));
        }
    }

    public function testEachFileHasTheAttributesOfEnterAsTheGeneratorMakesThem(): void
    {
        $store = static::getContainer()->get(MetadataStore::class);

        foreach ($store->all() as $model => $versions) {
            foreach ($versions as $version) {
                $attributes = (array) $store->read($model, $version)['attributes'];
                foreach (MetadataGenerator::enterAttributes() as $name => $attribute) {
                    $this->assertSame($attribute, $attributes[$name] ?? null, \sprintf('%s %s is not up to date. Run bin/console app:model:metadata --force.', $model, $version));
                }
            }
        }
    }

    public function testTheConfigFitsEachFile(): void
    {
        $store = static::getContainer()->get(MetadataStore::class);
        $overrides = static::getContainer()->get(MetadataOverrides::class);

        foreach ($store->all() as $model => $versions) {
            foreach ($versions as $version) {
                $this->assertSame([], $overrides->violations((array) $store->read($model, $version)));
            }
        }
    }

    public function testTheCurrentVersionIsTheNewestThatADataSetUses(): void
    {
        $this->assertSame([
            'Bench' => '0.0.1',
            'OffStreetParking' => '0.1.3',
            'OnStreetParking' => '0.1.4',
            'ParkingSpot' => '0.1.0',
            'PublicToilet' => '0.0.2',
        ], static::getContainer()->get(ModelUsage::class)->current());
    }
}
