<?php

declare(strict_types=1);

namespace App\Tests\ModelMetadata;

use App\ModelMetadata\MetadataGenerator;
use App\ModelMetadata\MetadataOverrides;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;

/**
 * Tests the keys of additionalInformation in app.model_metadata.
 */
class MetadataOverridesAdditionalInformationTest extends TestCase
{
    public function testItDescribesTheKeysAfterTheKeysOfEnter(): void
    {
        $overrides = new MetadataOverrides([
            'Toilet' => ['additionalInformation' => [
                'level' => ['type' => 'string', 'description' => 'The floor.'],
                'kind' => ['type' => 'string', 'enum' => ['a', 'b']],
            ]],
            'Toilet@1.0.0' => ['additionalInformation' => ['seats' => ['type' => 'integer']]],
        ]);

        $properties = $overrides->apply(self::metadata())['attributes']['additionalInformation']['properties'];

        $this->assertSame(['conflicts', 'level', 'kind', 'seats'], array_keys($properties));
        $this->assertSame(['description' => 'The floor.', 'type' => 'string', 'origin' => MetadataGenerator::ORIGIN_ENTER], $properties['level']);
        $this->assertSame(['type' => 'string', 'enum' => ['a', 'b'], 'origin' => MetadataGenerator::ORIGIN_ENTER], $properties['kind']);
        $this->assertSame(['type' => 'integer', 'origin' => MetadataGenerator::ORIGIN_ENTER], $properties['seats']);
    }

    public function testWithoutKeysTheAttributeDoesNotChange(): void
    {
        $metadata = new MetadataOverrides([])->apply(self::metadata());

        $this->assertSame(self::metadata()['attributes']['additionalInformation'], $metadata['attributes']['additionalInformation']);
    }

    public function testItTellsWhenTheKeysDoNotFit(): void
    {
        $keys = ['additionalInformation' => ['conflicts' => ['type' => 'object'], 'level' => ['type' => 'string']]];
        $ownAttribute = self::metadata();
        $ownAttribute['attributes']['additionalInformation'] = ['type' => 'object'];

        $this->assertSame(
            ['Toilet@1.0.0: the keys conflicts of "additionalInformation" have a description already.'],
            new MetadataOverrides(['Toilet' => $keys])->violations(self::metadata()),
        );
        $this->assertSame(
            ['Toilet@1.0.0 omits "additionalInformation", so it cannot describe its keys.'],
            new MetadataOverrides(['Toilet' => ['omit' => ['additionalInformation'], ...$keys]])->violations(self::metadata()),
        );
        $this->assertSame(
            ['Toilet@1.0.0: "additionalInformation" is not the attribute of enter, so the config cannot describe its keys.'],
            new MetadataOverrides(['Toilet' => $keys])->violations($ownAttribute),
        );
    }

    public function testItRefusesAKeyWithoutAType(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        new MetadataOverrides(['Toilet' => ['additionalInformation' => ['level' => ['description' => 'The floor.']]]]);
    }

    public function testItRefusesATypeThatIsNotAJsonType(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        new MetadataOverrides(['Toilet' => ['additionalInformation' => ['level' => ['type' => 'text']]]]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function metadata(): array
    {
        return [
            'model' => 'Toilet',
            'modelVersion' => '1.0.0',
            'required' => ['id'],
            'attributes' => [
                'name' => ['type' => 'string'],
                ...new MetadataGenerator([
                    'sourceId' => ['type' => 'string'],
                    'additionalInformation' => ['type' => 'object', 'properties' => ['conflicts' => ['type' => 'object']]],
                ])->enterAttributes(),
            ],
        ];
    }
}
