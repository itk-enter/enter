<?php

declare(strict_types=1);

namespace App\Tests\ModelMetadata;

use App\Conflation\Io\ConflationFetcher;
use App\Conflation\Io\MergedEntityFactory;
use App\ModelMetadata\MetadataGenerator;
use App\ModelMetadata\MetadataStore;
use App\Source\ModelContext;
use App\SourceImporter\AbstractSourceImporter;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Checks the files in models/ without the network. The step "Check the
 * metadata of the data models" in CI runs app:model:metadata --check, which
 * fetches the models and also finds a change to the config.
 */
class MetadataFilesTest extends KernelTestCase
{
    public function testTheVersionHasAFileForEachModelInModelContext(): void
    {
        $store = static::getContainer()->get(MetadataStore::class);
        $models = array_keys(ModelContext::MODELS);
        sort($models);

        $this->assertSame($models, $store->models(), 'Run bin/console app:model:metadata.');
    }

    public function testEachFileHasTheMetadataOfTheModelInItsName(): void
    {
        $directory = static::getContainer()->getParameter('kernel.project_dir').'/models';

        foreach (glob($directory.'/*/[A-Z]*.json') ?: [] as $path) {
            $this->assertMatchesRegularExpression(MetadataStore::METADATA_VERSION, basename(\dirname($path)));
            $metadata = (array) json_decode((string) file_get_contents($path), true, flags: \JSON_THROW_ON_ERROR);

            $this->assertSame(basename($path, '.json'), $metadata['model'] ?? null, \sprintf('%s does not fit its content.', $path));
        }
    }

    public function testTheAttributesOfEnterHaveTheNamesThatTheCodeUses(): void
    {
        $attributes = static::getContainer()->get(MetadataGenerator::class)->enterAttributes();

        $this->assertArrayHasKey(AbstractSourceImporter::SOURCE_ID_ATTRIBUTE, $attributes);
        $this->assertArrayHasKey(AbstractSourceImporter::METADATA_VERSION_ATTRIBUTE, $attributes);
        $this->assertArrayHasKey(MergedEntityFactory::CONFLICTS, $attributes[ConflationFetcher::ADDITIONAL_INFORMATION]['properties'] ?? []);
    }
}
