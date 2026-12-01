<?php

declare(strict_types=1);

namespace App\Tests\ModelMetadata;

use App\Conflation\Io\ConflationFetcher;
use App\Conflation\Io\MergedEntityFactory;
use App\ModelMetadata\MetadataBuilder;
use App\ModelMetadata\MetadataGenerator;
use App\SourceImporter\AbstractSourceImporter;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Checks the files in models/ without the network: the metadata that the
 * command makes from the fetched sources, the config and the code must be the
 * metadata in the files.
 */
class MetadataFilesTest extends KernelTestCase
{
    public function testTheMetadataFitsTheCode(): void
    {
        $this->assertSame([], static::getContainer()->get(MetadataBuilder::class)->check());
    }

    public function testTheAttributesOfEnterHaveTheNamesThatTheCodeUses(): void
    {
        $attributes = static::getContainer()->get(MetadataGenerator::class)->enterAttributes();

        $this->assertArrayHasKey(AbstractSourceImporter::SOURCE_ID_ATTRIBUTE, $attributes);
        $this->assertArrayHasKey(AbstractSourceImporter::RELEASE_ATTRIBUTE, $attributes);
        $this->assertArrayHasKey(MergedEntityFactory::CONFLICTS, $attributes[ConflationFetcher::ADDITIONAL_INFORMATION]['properties'] ?? []);
    }
}
