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
        $location = $this->locator()->locate('Kiosk', 'https://example.com/models/Kiosk/v1.2.3/shops/context.jsonld');

        $this->assertSame('Kiosk', $location->model);
        $this->assertSame('Kiosk/v1.2.3', $location->ref);
        $this->assertSame('https://example.com/models/Kiosk/v1.2.3/shops/context.jsonld', $location->contextUrl);
        $this->assertSame('https://example.com/models/Kiosk/v1.2.3/shops/Kiosk/schema.json', $location->schemaUrl);
        $this->assertSame('https://example.com/models/Kiosk/v1.2.3/shops/Kiosk/model.yaml', $location->modelUrl);
        $this->assertSame(['ref' => 'Kiosk/v1.2.3', 'context' => $location->contextUrl, 'schema' => $location->schemaUrl, 'model' => $location->modelUrl], $location->source());
    }

    public function testItTakesTheRefOfACommitFromTheContextUrl(): void
    {
        $location = $this->locator()->locate('Stall', 'https://other.example/parking/'.self::COMMIT.'/context.jsonld');

        $this->assertSame(self::COMMIT, $location->ref);
        $this->assertSame('https://other.example/parking/'.self::COMMIT.'/Stall/model.yaml', $location->modelUrl);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function refusedContexts(): iterable
    {
        yield 'a branch' => ['Stall', 'https://other.example/parking/main/context.jsonld', 'has the ref "main", which can change'];
        yield 'another place' => ['Stall', 'https://elsewhere.example/parking/'.self::COMMIT.'/context.jsonld', 'does not match https://other.example/parking/{ref}/context.jsonld'];
        yield 'a model without a location' => ['Unknown', 'https://example.com/models/v1.0.0/context.jsonld', 'Unknown has no location in app.model_locations.'];
    }

    #[DataProvider('refusedContexts')]
    public function testItRefusesAContextThatCanChangeOrThatItHasNoLocationFor(string $model, string $contextUrl, string $message): void
    {
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage($message);

        $this->locator()->locate($model, $contextUrl);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function wrongConfigs(): iterable
    {
        $urls = ['context' => 'https://a.example/{ref}/context.jsonld', 'schema' => 'https://a.example/{ref}/schema.json', 'model' => 'https://a.example/{ref}/model.yaml'];

        yield 'a key that is not a model' => [['Kiosk@1.0.0' => $urls]];
        yield 'a URL without the ref' => [['Kiosk' => [...$urls, 'schema' => 'https://a.example/schema.json']]];
        yield 'a URL that is not https' => [['Kiosk' => [...$urls, 'model' => 'http://a.example/{ref}/model.yaml']]];
        yield 'no context' => [['Kiosk' => ['schema' => $urls['schema'], 'model' => $urls['model']]]];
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
            'Kiosk' => [
                'context' => 'https://example.com/models/{ref}/shops/context.jsonld',
                'schema' => 'https://example.com/models/{ref}/shops/Kiosk/schema.json',
                'model' => 'https://example.com/models/{ref}/shops/Kiosk/model.yaml',
            ],
            'Stall' => [
                'context' => 'https://other.example/parking/{ref}/context.jsonld',
                'schema' => 'https://other.example/parking/{ref}/Stall/schema.json',
                'model' => 'https://other.example/parking/{ref}/Stall/model.yaml',
            ],
        ]);
    }
}
