<?php

declare(strict_types=1);

namespace App\Tests\ModelMetadata;

use App\ModelMetadata\ModelRepository;
use App\ModelMetadata\ModelVersion;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class ModelRepositoryTest extends TestCase
{
    public function testItGivesTheVersionsOfTheModelTheNewestFirstFromEachPage(): void
    {
        $pages = [];
        $firstPage = array_map(static fn (int $n): array => ['name' => 'Other/v0.0.'.$n], range(1, 98));
        $firstPage[] = ['name' => 'Bench/v0.0.2'];
        $firstPage[] = ['name' => 'Bench/v0.0.10'];
        $client = new MockHttpClient(static function (string $method, string $url) use (&$pages, $firstPage): MockResponse {
            parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
            $pages[] = $query['page'];

            return new MockResponse(json_encode('1' === $query['page'] ? $firstPage : [
                ['name' => 'Bench/v0.0.1'],
                ['name' => 'Bench/vnext'],
                ['name' => 'Bench/v0.0.3-beta'],
            ], \JSON_THROW_ON_ERROR));
        });

        $versions = new ModelRepository($client)->versions(new ModelVersion('Bench', '0.0.1', 'example/data-models', 'dataModel.PointOfInterest'));

        $this->assertSame(['0.0.10', '0.0.2', '0.0.1'], $versions);
        $this->assertSame(['1', '2'], $pages);
    }

    public function testItReadsTheDescriptionOfTheModelFromModelYaml(): void
    {
        $model = new ModelVersion('Bench', '0.0.1', 'example/data-models', 'dataModel.PointOfInterest');
        $client = new MockHttpClient(static function (string $method, string $url) use ($model): MockResponse {
            self::assertSame($model->modelYamlUrl(), $url);

            return new MockResponse("Bench:\n  description: A bench\n  properties:\n    name:\n      type: string\n  required: [id]\n");
        });

        $description = new ModelRepository($client)->modelYaml($model);

        $this->assertSame('A bench', $description['description']);
        $this->assertSame(['name' => ['type' => 'string']], $description['properties']);
    }

    public function testItFailsIfModelYamlDoesNotDescribeTheModel(): void
    {
        $client = new MockHttpClient(new MockResponse("Other:\n  properties: {}\n"));

        $this->expectException(\UnexpectedValueException::class);

        new ModelRepository($client)->modelYaml(new ModelVersion('Bench', '0.0.1', 'example/data-models', 'dataModel.PointOfInterest'));
    }
}
