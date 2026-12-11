<?php

declare(strict_types=1);

namespace App\Tests\ModelMetadata;

use App\ModelMetadata\EntityValidator;
use App\ModelMetadata\MetadataStore;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Tests EntityValidator with the metadata files in models/, and with a
 * temporary store for the rules of two versions.
 */
class EntityValidatorTest extends TestCase
{
    private const string BENCH_TYPE = 'https://itk-enter.github.io/data-models/dataModel.PointOfInterest/Bench';

    private ?string $directory = null;

    protected function tearDown(): void
    {
        if (null !== $this->directory) {
            new Filesystem()->remove($this->directory);
        }
    }

    public function testABenchThatFitsHasNoErrors(): void
    {
        $this->assertSame([], self::validator()->validate(self::bench(['name' => 'Bænk ved søen', 'seats' => 3]), 'v1'));
    }

    public function testAShortNameIsNotAType(): void
    {
        $this->assertSame(
            [['path' => '/type', 'message' => 'Version v1 of the metadata has no type "Bench". Use a type from /models/v1/index.json.']],
            self::validator()->validate(self::bench(['type' => 'Bench']), 'v1'),
        );
    }

    public function testEachValueThatDoesNotFitIsAnError(): void
    {
        $errors = self::validator()->validate(['type' => self::BENCH_TYPE, 'seats' => 'three', 'colour' => 'red'], 'v1');

        $this->assertEqualsCanonicalizing([
            ['path' => '/', 'message' => 'The required properties (location) are missing'],
            ['path' => '/', 'message' => 'Additional object properties are not allowed: colour'],
            ['path' => '/seats', 'message' => 'The data (string) must match the type: integer'],
        ], $errors);
    }

    public function testALocationThatFitsNoGeometryIsOneError(): void
    {
        $errors = self::validator()->validate(self::bench(['location' => ['type' => 'Point', 'coordinates' => [10.2]]]), 'v1');

        $this->assertCount(1, $errors);
        $this->assertSame('/location', $errors[0]['path']);
    }

    public function testTheEntityCannotGiveWhatTheApplicationSets(): void
    {
        $errors = self::validator()->validate(self::bench(['id' => 'urn:ngsi-ld:Bench:1', 'sourceId' => 'osm-bench', 'metadataVersion' => 'v1']), 'v1');

        $this->assertSame([['path' => '/', 'message' => 'Additional object properties are not allowed: id, sourceId, metadataVersion']], $errors);
    }

    public function testTheRequiredAttributesOfTheModelMustBeThere(): void
    {
        $errors = self::validator()->validate(['type' => 'https://smartdatamodels.org/dataModel.Parking/ParkingSpot', 'location' => ['type' => 'Point', 'coordinates' => [10.2, 56.1]]], 'v1');

        $this->assertSame([['path' => '/', 'message' => 'The required properties (status, category, refParkingSite) are missing']], $errors);
    }

    public function testAVersionThatDoesNotExistIsAnError(): void
    {
        $this->assertSame(
            [['path' => '/metadataVersion', 'message' => 'The metadata has no version "v999". The latest version is v1.']],
            self::validator()->validate(self::bench(), 'v999'),
        );
        $this->assertSame(
            [['path' => '/metadataVersion', 'message' => 'The metadata has no version "1.0". The latest version is none.']],
            new EntityValidator(new MetadataStore($this->directory()))->validate(self::bench(), '1.0'),
        );
    }

    public function testAnEntityWithoutAKnownTypeIsAnError(): void
    {
        $validator = self::validator();

        $this->assertSame([['path' => '/type', 'message' => 'The entity has no type.']], $validator->validate(['seats' => 3], 'v1'));
        $this->assertSame([['path' => '/type', 'message' => 'Version v1 of the metadata has no type "Kiosk". Use a type from /models/v1/index.json.']], $validator->validate(['type' => 'Kiosk'], 'v1'));
        $this->assertSame(
            [['path' => '/type', 'message' => 'Version v1 of the metadata has no type "https://example.com/Kiosk". Use a type from /models/v1/index.json.']],
            $validator->validate(['type' => 'https://example.com/Kiosk'], 'v1'),
        );
    }

    public function testTheVersionThatTheCallerGivesDecidesTheRules(): void
    {
        $store = new MetadataStore($this->directory());
        $location = ['type' => 'object'];
        $store->write('v1', ['model' => 'Kiosk', 'type' => 'https://example.com/Kiosk', 'required' => ['id', 'type', 'location'], 'attributes' => ['location' => $location]]);
        $store->write('v2', ['model' => 'Kiosk', 'type' => 'https://example.com/Kiosk', 'required' => ['id', 'type', 'location'], 'attributes' => ['location' => $location, 'seats' => ['type' => 'integer']]]);
        $validator = new EntityValidator($store);
        $kiosk = ['type' => 'https://example.com/Kiosk', 'location' => ['type' => 'Point', 'coordinates' => [10.2, 56.1]], 'seats' => 3];

        $this->assertSame([['path' => '/', 'message' => 'Additional object properties are not allowed: seats']], $validator->validate($kiosk, 'v1'));
        $this->assertSame([], $validator->validate($kiosk, 'v2'));
    }

    private static function validator(): EntityValidator
    {
        return new EntityValidator(new MetadataStore(\dirname(__DIR__, 2).'/models'));
    }

    /**
     * A bench with a location, and the given attributes.
     *
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    private static function bench(array $attributes = []): array
    {
        return ['type' => self::BENCH_TYPE, 'location' => ['type' => 'Point', 'coordinates' => [10.2039, 56.1629]], ...$attributes];
    }

    private function directory(): string
    {
        return $this->directory ??= sys_get_temp_dir().'/entity-validator-'.bin2hex(random_bytes(4));
    }
}
