<?php

declare(strict_types=1);

namespace App\Tests\ModelMetadata;

use App\ModelMetadata\MetadataRelease;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Checks without the network that the release in config/packages/release.yaml
 * has the metadata of the code. On a release branch, this test fails until
 * the release step (task models:release) ran.
 */
class ReleaseFilesTest extends KernelTestCase
{
    public function testTheReleaseHasTheMetadataOfTheCode(): void
    {
        $this->assertSame([], static::getContainer()->get(MetadataRelease::class)->check());
    }
}
