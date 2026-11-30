<?php

declare(strict_types=1);

namespace App\Tests\ModelMetadata;

use App\ModelMetadata\ModelVersion;
use PHPUnit\Framework\TestCase;

class ModelVersionTest extends TestCase
{
    private const string CONTEXT = 'https://raw.githubusercontent.com/example/data-models/Bench/v1.2.3/dataModel.PointOfInterest/context.jsonld';

    public function testItReadsTheVersionFromTheTagInTheContextUrl(): void
    {
        $version = ModelVersion::fromContextUrl('Bench', self::CONTEXT);

        $this->assertNotNull($version);
        $this->assertSame('Bench', $version->model);
        $this->assertSame('1.2.3', $version->version);
        $this->assertSame('example/data-models', $version->repository);
        $this->assertSame('dataModel.PointOfInterest', $version->domain);
        $this->assertSame('Bench/v1.2.3', $version->tag());
        $this->assertSame('https://raw.githubusercontent.com/example/data-models/Bench/v1.2.3/dataModel.PointOfInterest/Bench/model.yaml', $version->modelYamlUrl());
    }

    public function testABranchIsNotAVersion(): void
    {
        $this->assertNull(ModelVersion::fromContextUrl('ParkingSpot', 'https://raw.githubusercontent.com/example/dataModel.Parking/master/context.jsonld'));
    }

    public function testTheTagMustBeOfTheSameModel(): void
    {
        $this->assertNull(ModelVersion::fromContextUrl('PublicToilet', self::CONTEXT));
    }

    public function testItGivesAnotherVersionOfTheSameModel(): void
    {
        $other = ModelVersion::fromContextUrl('Bench', self::CONTEXT)?->withVersion('2.0.0');

        $this->assertNotNull($other);
        $this->assertSame('Bench/v2.0.0', $other->tag());
        $this->assertSame('example/data-models', $other->repository);
    }
}
