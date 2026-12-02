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
    public function testTheIndexHasAFileForEachModelInModelContext(): void
    {
        $index = static::getContainer()->get(MetadataStore::class)->index(MetadataStore::UNRELEASED);
        $models = array_keys(ModelContext::MODELS);
        sort($models);

        $this->assertSame($models, array_keys($index), 'Run bin/console app:model:metadata.');
    }

    public function testEachFileOfAnIndexExistsAndHasTheHashOfItsContent(): void
    {
        $directory = static::getContainer()->getParameter('kernel.project_dir').'/models';
        $store = static::getContainer()->get(MetadataStore::class);

        foreach (glob($directory.'/{unreleased,latest,releases/*}.json', \GLOB_BRACE) ?: [] as $path) {
            foreach ((array) json_decode((string) file_get_contents($path), true, flags: \JSON_THROW_ON_ERROR) as $model => $file) {
                $this->assertMatchesRegularExpression(MetadataStore::FILE, (string) $file);
                preg_match(MetadataStore::FILE, (string) $file, $matches);
                $metadata = $store->file((string) $file);

                $this->assertNotNull($metadata, \sprintf('%s has %s, but the file does not exist.', basename($path), $file));
                $this->assertSame([$model, MetadataStore::hashOf($metadata)], [$matches[1], $matches[2]], \sprintf('%s does not fit its content.', $file));
            }
        }
    }

    public function testTheAttributesOfEnterHaveTheNamesThatTheCodeUses(): void
    {
        $attributes = static::getContainer()->get(MetadataGenerator::class)->enterAttributes();

        $this->assertArrayHasKey(AbstractSourceImporter::SOURCE_ID_ATTRIBUTE, $attributes);
        $this->assertArrayHasKey(AbstractSourceImporter::RELEASE_ATTRIBUTE, $attributes);
        $this->assertArrayHasKey(MergedEntityFactory::CONFLICTS, $attributes[ConflationFetcher::ADDITIONAL_INFORMATION]['properties'] ?? []);
    }
}
