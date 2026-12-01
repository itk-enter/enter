<?php

declare(strict_types=1);

namespace App\Tests\ModelMetadata;

use App\ModelMetadata\ModelLocation;
use App\ModelMetadata\ModelRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class ModelRepositoryTest extends TestCase
{
    public function testItReadsTheVersionFromSchemaJson(): void
    {
        $location = self::location();
        $client = new MockHttpClient(static function (string $method, string $url) use ($location): MockResponse {
            self::assertSame($location->fileUrl('schema.json'), $url);

            return new MockResponse('{"$schemaVersion": "0.1.3", "title": "Bench"}');
        });

        $this->assertSame('0.1.3', new ModelRepository($client)->version($location));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function schemasWithoutAVersion(): iterable
    {
        yield 'no version' => ['{"title": "Bench"}'];
        yield 'a version that is not "1.2.3"' => ['{"$schemaVersion": "next"}'];
    }

    #[DataProvider('schemasWithoutAVersion')]
    public function testItFailsIfSchemaJsonHasNoVersion(string $schema): void
    {
        $this->expectException(\UnexpectedValueException::class);

        new ModelRepository(new MockHttpClient(new MockResponse($schema)))->version(self::location());
    }

    public function testItReadsTheDescriptionOfTheModelFromModelYaml(): void
    {
        $location = self::location();
        $client = new MockHttpClient(static function (string $method, string $url) use ($location): MockResponse {
            self::assertSame($location->fileUrl('model.yaml'), $url);

            return new MockResponse("Bench:\n  description: A bench\n  properties:\n    name:\n      type: string\n  required: [id]\n");
        });

        $description = new ModelRepository($client)->modelYaml($location);

        $this->assertSame('A bench', $description['description']);
        $this->assertSame(['name' => ['type' => 'string']], $description['properties']);
    }

    public function testItFailsIfModelYamlDoesNotDescribeTheModel(): void
    {
        $client = new MockHttpClient(new MockResponse("Other:\n  properties: {}\n"));

        $this->expectException(\UnexpectedValueException::class);

        new ModelRepository($client)->modelYaml(self::location());
    }

    private static function location(): ModelLocation
    {
        return new ModelLocation('Bench', 'example/data-models', 'dataModel.PointOfInterest/Bench', 'Bench/v0.0.1');
    }
}
