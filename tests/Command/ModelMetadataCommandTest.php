<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\ModelMetadata\MetadataOverrides;
use App\ModelMetadata\MetadataStore;
use App\ModelMetadata\ModelLocator;
use App\ModelMetadata\ModelRepository;
use App\Source\ModelContext;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Tests app:model:metadata with the models in ModelContext, a fake GitHub and
 * a temporary directory for the files.
 *
 * The fake GitHub serves context.jsonld, schema.json and model.yaml at each
 * ref, except for the model in $failing. The type of each model in
 * context.jsonld is https://example.com/{model}. The version in schema.json
 * of a tag is the version in the tag. The version in schema.json at a commit
 * is 0.1.0.
 */
class ModelMetadataCommandTest extends KernelTestCase
{
    private string $directory;

    /**
     * The URLs that the fake GitHub got.
     *
     * @var list<string>
     */
    private array $requests = [];

    /**
     * A model that the fake GitHub does not have, or null.
     */
    private ?string $failing = null;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/model-metadata-command-'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
        parent::tearDown();
    }

    public function testTheFirstRunWritesV1WithTheIndexAndTheListOfTheVersions(): void
    {
        $tester = $this->command();

        $this->assertSame(Command::SUCCESS, $tester->execute([]));

        $display = preg_replace('/\s+/', ' ', $tester->getDisplay());
        $this->assertCount(15, $this->requests);
        $this->assertStringContainsString('Wrote the metadata of Bench to v1/Bench.json.', $display);
        $this->assertStringContainsString('The metadata is in v1.', $display);

        $store = $this->store();
        $this->assertSame('v1', $store->latest());
        $this->assertSame(['Bench', 'OffStreetParking', 'OnStreetParking', 'ParkingSpot', 'PublicToilet'], $store->models());
        $this->assertSame('0.1.0', $store->metadata('ParkingSpot')['modelVersion'] ?? null);
        $this->assertSame('https://example.com/Bench', $store->metadata('Bench')['type'] ?? null);
        $this->assertSame('PublicToilet 0.0.2', $store->metadata('PublicToilet')['description'] ?? null);
        $this->assertSame($store->index('v1'), $store->readIndex('v1'));
        $this->assertSame(['latest' => '/models/v1/index.json', 'versions' => ['v1' => '/models/v1/index.json']], $store->readListing());
    }

    public function testASecondRunWithoutChangesWritesNothingAndTheCheckPasses(): void
    {
        $this->command()->execute([]);
        $files = array_map(md5_file(...), glob($this->directory.'/*/*.json') ?: []);

        $tester = $this->command();
        $this->assertSame(Command::SUCCESS, $tester->execute([]));

        $this->assertSame($files, array_map(md5_file(...), glob($this->directory.'/*/*.json') ?: []));
        $this->assertStringContainsString('No changes. The metadata is the same as in v1.', $tester->getDisplay());
        $this->assertSame(['v1'], $this->store()->versions());

        $check = $this->command();
        $this->assertSame(Command::SUCCESS, $check->execute(['--check' => true]));
        $this->assertStringContainsString('The metadata fits the code.', $check->getDisplay());
    }

    public function testAChangeWritesTheNextVersionAndKeepsTheOldVersion(): void
    {
        $this->command()->execute([]);
        $old = $this->store()->metadata('Bench', 'v1');

        $tester = $this->command(new MetadataOverrides(['Bench' => ['omit' => ['name']]]));
        $this->assertSame(Command::SUCCESS, $tester->execute([]));

        $store = $this->store();
        $this->assertSame(['v1', 'v2'], $store->versions());
        $this->assertSame($old, $store->metadata('Bench', 'v1'));
        $this->assertSame(['name'], $store->metadata('Bench')['omitted'] ?? null);
        $this->assertSame('/models/v2/index.json', $store->readListing()['latest'] ?? null);
        $this->assertStringContainsString('The metadata is in v2.', preg_replace('/\s+/', ' ', $tester->getDisplay()));
    }

    public function testReplaceWritesTheNewestVersionAgainAndRemovesTheFileOfAModelThatIsNotInModelContext(): void
    {
        $this->command()->execute([]);
        $this->store()->write('v1', ['model' => 'Kiosk']);

        $tester = $this->command(new MetadataOverrides(['Bench' => ['omit' => ['name']]]));
        $this->assertSame(Command::SUCCESS, $tester->execute(['--replace' => true]));

        $display = preg_replace('/\s+/', ' ', $tester->getDisplay());
        $this->assertSame(['v1'], $this->store()->versions());
        $this->assertSame(['name'], $this->store()->metadata('Bench', 'v1')['omitted'] ?? null);
        $this->assertStringContainsString('Wrote the metadata of Bench to v1/Bench.json.', $display);
        $this->assertStringContainsString('Removed v1/Kiosk.json, because ModelContext does not have Kiosk.', $display);
        $this->assertNotContains('Kiosk', $this->store()->models());
    }

    public function testAModelThatCannotBeReadMakesTheCommandWriteNothing(): void
    {
        $this->command()->execute([]);
        $old = $this->store()->metadata('PublicToilet');
        $this->failing = 'PublicToilet';

        $tester = $this->command(new MetadataOverrides(['Bench' => ['omit' => ['name']]]));

        $this->assertSame(Command::FAILURE, $tester->execute([]));
        $this->assertStringContainsString('Could not read PublicToilet at PublicToilet/v0.0.2:', preg_replace('/\s+/', ' ', $tester->getDisplay()));
        $this->assertSame(['v1'], $this->store()->versions());
        $this->assertSame($old, $this->store()->metadata('PublicToilet'));
    }

    public function testTheCheckFailsWhenTheFilesDoNotFitOrAModelCannotBeRead(): void
    {
        $this->command()->execute([]);
        $store = $this->store();
        $store->write('v1', ['model' => 'Bench']);
        $store->write('v1', ['model' => 'Kiosk']);
        $this->failing = 'PublicToilet';

        $tester = $this->command(new MetadataOverrides(['ParkingSpot' => ['omit' => ['missing']]]));

        $this->assertSame(Command::FAILURE, $tester->execute(['--check' => true]));
        $display = preg_replace('/\s+/', ' ', $tester->getDisplay());
        $this->assertStringContainsString('The metadata of Bench is not the same as in v1.', $display);
        $this->assertStringContainsString('Could not read PublicToilet at PublicToilet/v0.0.2:', $display);
        $this->assertStringContainsString('ParkingSpot@0.1.0 has no attribute "missing" to omit.', $display);
        $this->assertStringContainsString('v1 has Kiosk, but ModelContext does not.', $display);
        $this->assertStringContainsString('The index of v1 is not up to date.', $display);
    }

    public function testItFailsIfTheConfigDoesNotFitAndWritesNothing(): void
    {
        $models = ModelContext::MODELS;
        unset($models['PublicToilet']);

        $tester = $this->command(new MetadataOverrides(['Bench' => ['omit' => ['missing']]]), new ModelLocator($models));

        $this->assertSame(Command::FAILURE, $tester->execute([]));
        $this->assertStringContainsString('Bench@0.0.1 has no attribute "missing" to omit.', preg_replace('/\s+/', ' ', $tester->getDisplay()));
        $this->assertSame([], $this->store()->versions());
    }

    private function command(?MetadataOverrides $overrides = null, ?ModelLocator $locator = null): CommandTester
    {
        self::ensureKernelShutdown();
        $kernel = self::bootKernel();
        $container = static::getContainer();
        $container->set(ModelRepository::class, new ModelRepository(new MockHttpClient($this->gitHub(...))));
        $container->set(MetadataStore::class, $this->store());
        if (null !== $overrides) {
            $container->set(MetadataOverrides::class, $overrides);
        }
        if (null !== $locator) {
            $container->set(ModelLocator::class, $locator);
        }

        return new CommandTester(new Application($kernel)->find('app:model:metadata'));
    }

    private function store(): MetadataStore
    {
        return new MetadataStore($this->directory);
    }

    private function gitHub(string $method, string $url): MockResponse
    {
        $this->requests[] = $url;
        if (str_ends_with($url, '/context.jsonld') && (null === $this->failing || !str_contains($url, '/'.$this->failing.'/'))) {
            return new MockResponse(json_encode(['@context' => array_map(static fn (string $model): string => 'https://example.com/'.$model, array_combine(array_keys(ModelContext::MODELS), array_keys(ModelContext::MODELS)))], \JSON_THROW_ON_ERROR));
        }
        if ((null !== $this->failing && str_contains($url, '/'.$this->failing.'/')) || 1 !== preg_match('#/(?:\w+/v([\d.]+)|[0-9a-f]{40})/(?:.+/)?(\w+)/(schema\.json|model\.yaml)$#', $url, $matches)) {
            return new MockResponse('', ['http_code' => 404]);
        }

        [, $version, $model, $file] = $matches;
        $version = '' === $version ? '0.1.0' : $version;

        return new MockResponse('schema.json' === $file
            ? json_encode(['$schemaVersion' => $version], \JSON_THROW_ON_ERROR)
            : \sprintf("%s:\n  description: %s %s\n  properties:\n    name:\n      type: string\n  required: [id]\n", $model, $model, $version));
    }
}
