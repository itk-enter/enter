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
    /**
     * @return iterable<string, array{string}>
     */
    public static function contextsWithTheType(): iterable
    {
        yield 'an IRI' => ['{"@context": {"Kiosk": "https://example.com/Kiosk", "name": "https://schema.org/name"}}'];
        yield 'a term with @id' => ['{"@context": {"Kiosk": {"@id": "https://example.com/Kiosk"}}}'];
    }

    #[DataProvider('contextsWithTheType')]
    public function testItReadsTheTypeFromContextJsonld(string $context): void
    {
        $location = self::location();
        $client = new MockHttpClient(static function (string $method, string $url) use ($location, $context): MockResponse {
            self::assertSame($location->contextUrl, $url);

            return new MockResponse($context);
        });

        $this->assertSame('https://example.com/Kiosk', new ModelRepository($client)->type($location));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function contextsWithoutTheType(): iterable
    {
        yield 'no term' => ['{"@context": {"Other": "https://example.com/Other"}}'];
        yield 'no IRI' => ['{"@context": {"Kiosk": "Kiosk"}}'];
        yield 'no @context' => ['{"Kiosk": "https://example.com/Kiosk"}'];
    }

    #[DataProvider('contextsWithoutTheType')]
    public function testItFailsIfContextJsonldHasNoType(string $context): void
    {
        $this->expectException(\UnexpectedValueException::class);

        new ModelRepository(new MockHttpClient(new MockResponse($context)))->type(self::location());
    }

    public function testItReadsTheVersionFromSchemaJson(): void
    {
        $location = self::location();
        $client = new MockHttpClient(static function (string $method, string $url) use ($location): MockResponse {
            self::assertSame($location->schemaUrl, $url);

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
            self::assertSame($location->modelUrl, $url);

            return new MockResponse("Kiosk:\n  description: A bench\n  properties:\n    name:\n      type: string\n  required: [id]\n");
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
        return new ModelLocation('Kiosk', 'Kiosk/v0.0.1', 'https://example.com/Kiosk/v0.0.1/context.jsonld', 'https://example.com/Kiosk/v0.0.1/Kiosk/schema.json', 'https://example.com/Kiosk/v0.0.1/Kiosk/model.yaml');
    }
}
