<?php

declare(strict_types=1);

namespace App\Tests\ModelMetadata;

use App\ModelMetadata\MetadataGenerator;
use App\ModelMetadata\ModelLocation;
use PHPUnit\Framework\TestCase;

class MetadataGeneratorTest extends TestCase
{
    public function testItKeepsTheAttributesOfTheModelAndAddsTheAttributesOfEnter(): void
    {
        $location = new ModelLocation('Bench', 'example/data-models', 'dataModel.PointOfInterest/Bench', 'Bench/v0.0.1');
        $seats = ['type' => 'integer', 'minimum' => 1, 'x-ngsi' => ['type' => 'Property']];

        $metadata = new MetadataGenerator()->generate($location, '0.0.1', [
            'description' => 'A bench',
            'properties' => ['seats' => $seats],
            'required' => ['id', 'type'],
        ]);

        $this->assertSame('Bench', $metadata['model']);
        $this->assertSame('0.0.1', $metadata['version']);
        $this->assertSame('A bench', $metadata['description']);
        $this->assertSame(['repository' => 'example/data-models', 'path' => 'dataModel.PointOfInterest/Bench', 'ref' => 'Bench/v0.0.1'], $metadata['source']);
        $this->assertSame($location->fileUrl('model.yaml'), $metadata['generatedFrom']);
        $this->assertSame(['id', 'type'], $metadata['required']);
        $this->assertSame(['seats', 'sourceId', 'additionalInformation'], array_keys($metadata['attributes']));
        $this->assertSame($seats, $metadata['attributes']['seats']);
        $this->assertSame(MetadataGenerator::ORIGIN_ENTER, $metadata['attributes']['sourceId']['origin']);
    }

    public function testAnAttributeOfTheModelComesBeforeTheAttributeOfEnterWithTheSameName(): void
    {
        $own = ['type' => 'object', 'description' => 'The model has it'];

        $metadata = new MetadataGenerator()->generate(
            new ModelLocation('Bench', 'example/data-models', 'dataModel.PointOfInterest/Bench', 'Bench/v0.0.1'),
            '0.0.1',
            ['properties' => ['additionalInformation' => $own]],
        );

        $this->assertSame($own, $metadata['attributes']['additionalInformation']);
        $this->assertNull($metadata['description']);
        $this->assertSame([], $metadata['required']);
    }
}
