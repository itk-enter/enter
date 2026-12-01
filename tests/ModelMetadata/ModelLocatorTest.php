<?php

declare(strict_types=1);

namespace App\Tests\ModelMetadata;

use App\ModelMetadata\ModelLocator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;

class ModelLocatorTest extends TestCase
{
    private const string COMMIT = 'be8db6f7ae5a1e015555b787f9abbb5aefb2633b';

    public function testItTakesTheRefOfATagFromTheContextUrl(): void
    {
        $location = $this->locator()->locate('Bench', 'https://raw.githubusercontent.com/example/data-models/Bench/v1.2.3/dataModel.PointOfInterest/context.jsonld');

        $this->assertSame('Bench', $location->model);
        $this->assertSame('example/data-models', $location->repository);
        $this->assertSame('dataModel.PointOfInterest/Bench', $location->path);
        $this->assertSame('Bench/v1.2.3', $location->ref);
        $this->assertSame('https://raw.githubusercontent.com/example/data-models/Bench/v1.2.3/dataModel.PointOfInterest/Bench/schema.json', $location->fileUrl('schema.json'));
    }

    public function testItTakesTheRefOfACommitFromAContextUrlInTheRootOfTheRepository(): void
    {
        $location = $this->locator()->locate('ParkingSpot', 'https://raw.githubusercontent.com/example/dataModel.Parking/'.self::COMMIT.'/context.jsonld');

        $this->assertSame(self::COMMIT, $location->ref);
        $this->assertSame('https://raw.githubusercontent.com/example/dataModel.Parking/'.self::COMMIT.'/ParkingSpot/model.yaml', $location->fileUrl('model.yaml'));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function refusedContexts(): iterable
    {
        yield 'a branch' => ['ParkingSpot', 'https://raw.githubusercontent.com/example/dataModel.Parking/master/context.jsonld', 'is not a tag or a commit in example/dataModel.Parking'];
        yield 'another repository' => ['ParkingSpot', 'https://raw.githubusercontent.com/other/dataModel.Parking/'.self::COMMIT.'/context.jsonld', 'is not a tag or a commit in example/dataModel.Parking'];
        yield 'a model without a location' => ['Unknown', 'https://raw.githubusercontent.com/example/data-models/Unknown/v1.0.0/context.jsonld', 'Unknown has no location in app.model_locations.'];
    }

    #[DataProvider('refusedContexts')]
    public function testItRefusesAContextThatCanChangeOrThatItHasNoLocationFor(string $model, string $contextUrl, string $message): void
    {
        $this->assertNull($this->locator()->find($model, $contextUrl));

        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage($message);

        $this->locator()->locate($model, $contextUrl);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function wrongConfigs(): iterable
    {
        yield 'a key that is not a model' => [['Bench@1.0.0' => ['repository' => 'a/b', 'path' => 'c']]];
        yield 'a repository without an owner' => [['Bench' => ['repository' => 'data-models', 'path' => 'c']]];
        yield 'a path that goes up' => [['Bench' => ['repository' => 'a/b', 'path' => 'c/../d']]];
        yield 'a path with a slash at the end' => [['Bench' => ['repository' => 'a/b', 'path' => 'c/']]];
        yield 'no path' => [['Bench' => ['repository' => 'a/b']]];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('wrongConfigs')]
    public function testItRefusesAWrongConfig(array $config): void
    {
        $this->expectException(InvalidConfigurationException::class);

        new ModelLocator($config);
    }

    private function locator(): ModelLocator
    {
        return new ModelLocator([
            'Bench' => ['repository' => 'example/data-models', 'path' => 'dataModel.PointOfInterest/Bench'],
            'ParkingSpot' => ['repository' => 'example/dataModel.Parking', 'path' => 'ParkingSpot'],
        ]);
    }
}
