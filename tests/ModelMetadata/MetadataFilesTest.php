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
    public function testEachVersionThatADataSetUsesHasAFile(): void
    {
        $store = static::getContainer()->get(MetadataStore::class);

        foreach (static::getContainer()->get(ModelUsage::class)->versions() as $key => ['version' => $version, 'dataSets' => $dataSets]) {
            $this->assertTrue($store->has($version->model, $version->version), \sprintf('%s has no file in models/, but %s use it. Run bin/console app:model:metadata.', $key, implode(', ', $dataSets)));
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
        $this->assertSame(['Bench' => '0.0.1', 'PublicToilet' => '0.0.2'], static::getContainer()->get(ModelUsage::class)->current());
    }
}
