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
        $location = self::location();
        $seats = ['type' => 'integer', 'minimum' => 1, 'x-ngsi' => ['type' => 'Property']];

        $metadata = self::generator()->generate($location, '0.0.1', [
            'description' => 'A kiosk',
            'properties' => ['seats' => $seats],
            'required' => ['id', 'type'],
        ]);

        $this->assertSame('Kiosk', $metadata['model']);
        $this->assertSame('0.0.1', $metadata['modelVersion']);
        $this->assertSame('A kiosk', $metadata['description']);
        $this->assertSame($location->source(), $metadata['source']);
        $this->assertSame(['id', 'type'], $metadata['required']);
        $this->assertSame(['seats', 'sourceId', 'additionalInformation'], array_keys($metadata['attributes']));
        $this->assertSame($seats, $metadata['attributes']['seats']);
        $this->assertSame(['type' => 'string', 'origin' => MetadataGenerator::ORIGIN_ENTER], $metadata['attributes']['sourceId']);
        $this->assertSame(['type' => 'object', 'origin' => MetadataGenerator::ORIGIN_ENTER], $metadata['attributes']['additionalInformation']['properties']['conflicts']);
        $this->assertSame(MetadataGenerator::ORIGIN_ENTER, $metadata['attributes']['additionalInformation']['origin']);
    }

    public function testAnAttributeOfTheModelComesBeforeTheAttributeOfEnterWithTheSameName(): void
    {
        $own = ['type' => 'object', 'description' => 'The model has it'];

        $metadata = self::generator()->generate(self::location(), '0.0.1', ['properties' => ['additionalInformation' => $own]]);

        $this->assertSame($own, $metadata['attributes']['additionalInformation']);
        $this->assertNull($metadata['description']);
        $this->assertSame([], $metadata['required']);
    }

    private static function generator(): MetadataGenerator
    {
        return new MetadataGenerator([
            'sourceId' => ['type' => 'string'],
            'additionalInformation' => ['type' => 'object', 'properties' => ['conflicts' => ['type' => 'object']]],
        ]);
    }

    private static function location(): ModelLocation
    {
        return new ModelLocation('Kiosk', 'Kiosk/v0.0.1', 'https://example.com/v/context.jsonld', 'https://example.com/v/schema.json', 'https://example.com/v/model.yaml');
    }
}
