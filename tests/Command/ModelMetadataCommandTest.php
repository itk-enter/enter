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
 * a temporary directory for the files, in the version v7.
 *
 * The fake GitHub serves context.jsonld, schema.json and model.yaml at each
 * ref, except for the model in $failing. The type of each model in
 * context.jsonld is https://example.com/{model}. The version in schema.json of a tag is the version
 * in the tag. The version in schema.json at a commit is 0.1.0.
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

    public function testItFetchesEachModelAndWritesItsFileAndTheIndex(): void
    {
        $tester = $this->command();

        $this->assertSame(Command::SUCCESS, $tester->execute([]));

        $display = preg_replace('/\s+/', ' ', $tester->getDisplay());
        $this->assertCount(15, $this->requests);
        $this->assertStringContainsString('Wrote the metadata of Bench to v7/Bench.json.', $display);

        $store = $this->store();
        $this->assertSame(['Bench', 'OffStreetParking', 'OnStreetParking', 'ParkingSpot', 'PublicToilet'], $store->models());
        $this->assertSame('0.1.0', $store->metadata('ParkingSpot')['modelVersion'] ?? null);
        $this->assertSame('PublicToilet 0.0.2', $store->metadata('PublicToilet')['description'] ?? null);
    }

    public function testASecondRunWritesNothingAndTheCheckPasses(): void
    {
        $this->command()->execute([]);
        $files = array_map(md5_file(...), glob($this->directory.'/v7/*.json') ?: []);

        $tester = $this->command();
        $this->assertSame(Command::SUCCESS, $tester->execute([]));

        $this->assertSame($files, array_map(md5_file(...), glob($this->directory.'/v7/*.json') ?: []));
        $this->assertStringNotContainsString('Wrote the metadata of', $tester->getDisplay());

        $check = $this->command();
        $this->assertSame(Command::SUCCESS, $check->execute(['--check' => true]));
        $this->assertStringContainsString('The metadata fits the code.', $check->getDisplay());
    }

    public function testAModelThatCannotBeReadKeepsItsOldFile(): void
    {
        $this->command()->execute([]);
        $old = $this->store()->metadata('PublicToilet');
        $this->failing = 'PublicToilet';

        $tester = $this->command();

        $this->assertSame(Command::FAILURE, $tester->execute([]));
        $this->assertStringContainsString('Could not read PublicToilet at PublicToilet/v0.0.2:', preg_replace('/\s+/', ' ', $tester->getDisplay()));
        $this->assertNotNull($old);
        $this->assertSame($old, $this->store()->metadata('PublicToilet'));
    }

    public function testItWritesTheFileAgainAfterAChangeAndRemovesTheFileOfAModelThatIsNotInModelContext(): void
    {
        $this->command()->execute([]);
        $this->store()->write(['model' => 'Kiosk']);

        $tester = $this->command(new MetadataOverrides(['Bench' => ['omit' => ['name']]]));
        $this->assertSame(Command::SUCCESS, $tester->execute([]));

        $display = preg_replace('/\s+/', ' ', $tester->getDisplay());
        $this->assertSame(['name'], $this->store()->metadata('Bench')['omitted'] ?? null);
        $this->assertStringContainsString('Wrote the metadata of Bench to v7/Bench.json.', $display);
        $this->assertStringContainsString('Removed v7/Kiosk.json, because ModelContext does not have Kiosk.', $display);
        $this->assertNotContains('Kiosk', $this->store()->models());
    }

    public function testTheCheckFailsWhenTheFilesDoNotFitOrAModelCannotBeRead(): void
    {
        $this->command()->execute([]);
        $store = $this->store();
        $store->write(['model' => 'Bench']);
        $store->write(['model' => 'Kiosk']);
        $this->failing = 'PublicToilet';

        $tester = $this->command(new MetadataOverrides(['ParkingSpot' => ['omit' => ['missing']]]));

        $this->assertSame(Command::FAILURE, $tester->execute(['--check' => true]));
        $display = preg_replace('/\s+/', ' ', $tester->getDisplay());
        $this->assertStringContainsString('The metadata of Bench in v7 is not up to date.', $display);
        $this->assertStringContainsString('Could not read PublicToilet at PublicToilet/v0.0.2:', $display);
        $this->assertStringContainsString('ParkingSpot@0.1.0 has no attribute "missing" to omit.', $display);
        $this->assertStringContainsString('v7 has Kiosk, but ModelContext does not.', $display);
    }

    public function testItWritesOnlyTheModelsInModelContextAndFailsIfTheConfigDoesNotFit(): void
    {
        $models = ModelContext::MODELS;
        unset($models['PublicToilet']);

        $tester = $this->command(new MetadataOverrides(['Bench' => ['omit' => ['missing']]]), new ModelLocator($models));

        $this->assertSame(Command::FAILURE, $tester->execute([]));
        $this->assertStringContainsString('Bench@0.0.1 has no attribute "missing" to omit.', preg_replace('/\s+/', ' ', $tester->getDisplay()));
        $this->assertSame(['OffStreetParking', 'OnStreetParking', 'ParkingSpot'], $this->store()->models());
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
        return new MetadataStore($this->directory, 'v7');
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
