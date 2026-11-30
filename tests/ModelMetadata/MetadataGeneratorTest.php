<?php

declare(strict_types=1);

namespace App\Tests\ModelMetadata;

use App\ModelMetadata\MetadataGenerator;
use App\ModelMetadata\ModelVersion;
use PHPUnit\Framework\TestCase;

class MetadataGeneratorTest extends TestCase
{
    public function testItKeepsTheAttributesOfTheModelAndAddsTheAttributesOfEnter(): void
    {
        $model = new ModelVersion('Bench', '0.0.1', 'example/data-models', 'dataModel.PointOfInterest');
        $seats = ['type' => 'integer', 'minimum' => 1, 'x-ngsi' => ['type' => 'Property']];

        $metadata = new MetadataGenerator()->generate($model, [
            'description' => 'A bench',
            'properties' => ['seats' => $seats],
            'required' => ['id', 'type'],
        ]);

        $this->assertSame('Bench', $metadata['model']);
        $this->assertSame('0.0.1', $metadata['version']);
        $this->assertSame('A bench', $metadata['description']);
        $this->assertSame($model->modelYamlUrl(), $metadata['generatedFrom']);
        $this->assertSame(['id', 'type'], $metadata['required']);
        $this->assertSame(['seats', 'sourceId', 'additionalInformation'], array_keys($metadata['attributes']));
        $this->assertSame($seats, $metadata['attributes']['seats']);
        $this->assertSame(MetadataGenerator::ORIGIN_ENTER, $metadata['attributes']['sourceId']['origin']);
    }

    public function testAnAttributeOfTheModelComesBeforeTheAttributeOfEnterWithTheSameName(): void
    {
        $own = ['type' => 'object', 'description' => 'The model has it'];

        $metadata = new MetadataGenerator()->generate(
            new ModelVersion('Bench', '0.0.1', 'example/data-models', 'dataModel.PointOfInterest'),
            ['properties' => ['additionalInformation' => $own]],
        );

        $this->assertSame($own, $metadata['attributes']['additionalInformation']);
        $this->assertNull($metadata['description']);
        $this->assertSame([], $metadata['required']);
    }
}
