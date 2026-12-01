<?php

declare(strict_types=1);

namespace App\Tests\ModelMetadata;

use App\ModelMetadata\MetadataOverrides;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;

class MetadataOverridesTest extends TestCase
{
    public function testWithoutConfigTheMetadataHasAllTheAttributes(): void
    {
        $metadata = new MetadataOverrides([])->apply(self::metadata());

        $this->assertSame([], $metadata['omitted']);
        $this->assertSame(self::metadata()['attributes'], $metadata['attributes']);
    }

    public function testItOmitsAttributesAndGivesEnums(): void
    {
        $overrides = new MetadataOverrides(['Toilet' => [
            'omit' => ['note', 'colour'],
            'attributes' => [
                'currency' => ['enum' => ['DKK']],
                'access' => ['enum' => ['public']],
                'gender' => ['enum' => ['female', 'male']],
            ],
        ]]);

        $metadata = $overrides->apply(self::metadata());

        $this->assertSame(['colour', 'note'], $metadata['omitted']);
        $this->assertArrayNotHasKey('note', $metadata['attributes']);
        $this->assertSame(['type' => 'string', 'enum' => ['DKK'], 'overridden' => ['enum']], $metadata['attributes']['currency']);
        $this->assertSame(['public'], $metadata['attributes']['access']['enum']);
        $this->assertSame(['female', 'male'], $metadata['attributes']['gender']['items']['enum']);
        $this->assertSame(['enum'], $metadata['attributes']['gender']['overridden']);
        $this->assertSame([], $overrides->violations(self::metadata()));
    }

    public function testAnEntryForAVersionAppliesOnlyToThatVersion(): void
    {
        $overrides = new MetadataOverrides([
            'Toilet' => ['omit' => ['note']],
            'Toilet@1.0.0' => ['omit' => ['colour'], 'attributes' => ['currency' => ['enum' => ['EUR']]]],
            'Toilet@2.0.0' => ['omit' => ['access']],
        ]);

        $metadata = $overrides->apply(self::metadata());

        $this->assertSame(['colour', 'note'], $metadata['omitted']);
        $this->assertSame(['EUR'], $metadata['attributes']['currency']['enum']);
        $this->assertArrayHasKey('access', $metadata['attributes']);
    }

    public function testItTellsWhatDoesNotFitTheModel(): void
    {
        $overrides = new MetadataOverrides(['Toilet' => [
            'omit' => ['missing', 'location'],
            'attributes' => [
                'unknown' => ['enum' => ['a']],
                'seats' => ['enum' => [1]],
                'access' => ['enum' => ['public', 'secret']],
            ],
        ]]);

        $this->assertSame([
            'Toilet@1.0.0 has no attribute "missing" to omit.',
            'Toilet@1.0.0 cannot omit "location", because the model requires it.',
            'Toilet@1.0.0 has no attribute "unknown" to give an enum.',
            'Toilet@1.0.0: "seats" is not a string or an enum, so it cannot have an enum.',
            'Toilet@1.0.0: the enum of "access" can only have values of the model: public, customers.',
        ], $overrides->violations(self::metadata()));

        $this->expectException(\LogicException::class);
        $overrides->apply(self::metadata());
    }

    public function testItRefusesAKeyThatIsNotAModel(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        new MetadataOverrides(['Toilet@latest' => ['omit' => ['note']]]);
    }

    public function testItRefusesAnEnumWithoutValues(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        new MetadataOverrides(['Toilet' => ['attributes' => ['access' => ['enum' => []]]]]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function metadata(): array
    {
        return [
            'model' => 'Toilet',
            'modelVersion' => '1.0.0',
            'required' => ['id', 'location'],
            'attributes' => [
                'location' => ['type' => 'object'],
                'note' => ['type' => 'string'],
                'colour' => ['type' => 'string'],
                'currency' => ['type' => 'string'],
                'access' => ['type' => 'string', 'enum' => ['public', 'customers']],
                'gender' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['female', 'male', 'unisex']]],
                'seats' => ['type' => 'integer'],
            ],
        ];
    }
}
