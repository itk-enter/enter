<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Conflation\ConflationManager;
use App\Geo\Wgs84Transformer;
use App\ModelMetadata\MetadataOverrides;
use App\ModelMetadata\MetadataStore;
use App\ModelMetadata\ModelLocator;
use App\ModelMetadata\ModelRepository;
use App\Ngsi\NgsiEntity;
use App\Source\DataType;
use App\Source\Definition;
use App\Source\SourceInterface;
use App\SourceManager;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Tests app:model:metadata with the data sets of the app, a fake GitHub and a
 * temporary directory for the files.
 *
 * The fake GitHub serves schema.json and model.yaml at each ref, except for
 * the model in $failing. The version
 * in schema.json of a tag is the version in the tag. The version in
 * schema.json at a commit is 0.1.0.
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
        $this->assertCount(10, $this->requests);
        $this->assertMatchesRegularExpression('/The metadata of Bench is in Bench-2026-12-01_[0-9a-f]{8}\.json\./', $display);

        $store = $this->store();
        $this->assertSame(['Bench', 'OffStreetParking', 'OnStreetParking', 'ParkingSpot', 'PublicToilet'], array_keys($store->index(MetadataStore::UNRELEASED)));
        $this->assertSame('0.1.0', $store->metadata('ParkingSpot')['modelVersion'] ?? null);
        $this->assertSame('PublicToilet 0.0.2', $store->metadata('PublicToilet')['description'] ?? null);
    }

    public function testASecondRunWritesNothingAndTheCheckPasses(): void
    {
        $this->command()->execute([]);
        $files = glob($this->directory.'/files/*.json');

        $tester = $this->command();
        $this->assertSame(Command::SUCCESS, $tester->execute([]));

        $this->assertSame($files, glob($this->directory.'/files/*.json'));
        $this->assertStringNotContainsString('The metadata of', $tester->getDisplay());

        $check = $this->command();
        $this->assertSame(Command::SUCCESS, $check->execute(['--check' => true]));
        $this->assertStringContainsString('The metadata fits the code.', $check->getDisplay());
    }

    public function testAModelThatCannotBeReadKeepsItsOldFile(): void
    {
        $this->command()->execute([]);
        $old = $this->store()->index(MetadataStore::UNRELEASED)['PublicToilet'];
        $this->failing = 'PublicToilet';

        $tester = $this->command();

        $this->assertSame(Command::FAILURE, $tester->execute([]));
        $this->assertStringContainsString('Could not read PublicToilet at PublicToilet/v0.0.2:', preg_replace('/\s+/', ' ', $tester->getDisplay()));
        $this->assertSame($old, $this->store()->index(MetadataStore::UNRELEASED)['PublicToilet']);
        $this->assertNotNull($this->store()->file($old));
    }

    public function testItRemovesTheFileThatTheIndexNoLongerHasAfterAChange(): void
    {
        $this->command()->execute([]);
        $old = $this->store()->index(MetadataStore::UNRELEASED)['Bench'];

        $tester = $this->command(new MetadataOverrides(['Bench' => ['omit' => ['name']]]));
        $this->assertSame(Command::SUCCESS, $tester->execute([]));

        $new = $this->store()->index(MetadataStore::UNRELEASED)['Bench'];
        $this->assertNotSame($old, $new);
        $this->assertNull($this->store()->file($old));
        $this->assertStringContainsString(\sprintf('Removed %s, because no index has it.', $old), preg_replace('/\s+/', ' ', $tester->getDisplay()));
    }

    public function testTheCheckFailsWhenTheFilesDoNotFitOrAModelCannotBeRead(): void
    {
        $this->command()->execute([]);
        $store = $this->store();
        $index = $store->index(MetadataStore::UNRELEASED);
        $store->writeIndex(MetadataStore::UNRELEASED, [...$index, 'Bench' => 'Bench-2026-01-01_00000000.json', 'Kiosk' => 'Kiosk-2026-01-01_00000000.json']);
        $this->failing = 'PublicToilet';

        $tester = $this->command(new MetadataOverrides(['ParkingSpot' => ['omit' => ['missing']]]));

        $this->assertSame(Command::FAILURE, $tester->execute(['--check' => true]));
        $display = preg_replace('/\s+/', ' ', $tester->getDisplay());
        $this->assertStringContainsString('The metadata of Bench is not up to date.', $display);
        $this->assertStringContainsString('Could not read PublicToilet at PublicToilet/v0.0.2:', $display);
        $this->assertStringContainsString('ParkingSpot@0.1.0 has no attribute "missing" to omit.', $display);
        $this->assertStringContainsString('The index has Kiosk, but no data set uses it.', $display);
    }

    public function testItWritesTheOtherModelsAndFailsIfADataSetHasNoLocationOrTheConfigDoesNotFit(): void
    {
        $locations = static::getContainer()->getParameter('app.model_locations');
        self::assertIsArray($locations);
        unset($locations['PublicToilet']);

        $tester = $this->command(new MetadataOverrides(['Bench' => ['omit' => ['missing']]]), new ModelLocator($locations));

        $this->assertSame(Command::FAILURE, $tester->execute([]));
        $display = preg_replace('/\s+/', ' ', $tester->getDisplay());
        $this->assertStringContainsString('PublicToilet has no location in app.model_locations. Data sets: findtoilet-public-toilet,', $display);
        $this->assertStringContainsString('Bench@0.0.1 has no attribute "missing" to omit.', $display);
        $this->assertSame(['OffStreetParking', 'OnStreetParking', 'ParkingSpot'], array_keys($this->store()->index(MetadataStore::UNRELEASED)));
    }

    public function testItFailsIfTheDataSetsOfAModelUseTwoRefs(): void
    {
        $context = 'https://raw.githubusercontent.com/itk-enter/data-models/Bench/v%s/dataModel.PointOfInterest/context.jsonld';
        $tester = $this->command(sources: [self::source('bench-a', 'Bench', \sprintf($context, '0.0.1')), self::source('bench-b', 'Bench', \sprintf($context, '0.0.2'))]);

        $this->assertSame(Command::FAILURE, $tester->execute(['--check' => true]));
        $this->assertStringContainsString('The data sets of Bench use 2 refs: Bench/v0.0.1, Bench/v0.0.2. Use one ref. Data sets: bench-a, bench-b.', preg_replace('/\s+/', ' ', $tester->getDisplay()));
    }

    /**
     * @param list<SourceInterface>|null $sources the data sets, or null for the data sets of the app
     */
    private function command(?MetadataOverrides $overrides = null, ?ModelLocator $locator = null, ?array $sources = null): CommandTester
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
        if (null !== $sources) {
            $container->set(SourceManager::class, new SourceManager($sources));
            $container->set(ConflationManager::class, new ConflationManager([]));
        }

        return new CommandTester(new Application($kernel)->find('app:model:metadata'));
    }

    private function store(): MetadataStore
    {
        return new MetadataStore($this->directory, new MockClock('2026-12-01 12:00'));
    }

    private function gitHub(string $method, string $url): MockResponse
    {
        $this->requests[] = $url;
        if ((null !== $this->failing && str_contains($url, '/'.$this->failing.'/')) || 1 !== preg_match('#/(?:\w+/v([\d.]+)|[0-9a-f]{40})/(?:.+/)?(\w+)/(schema\.json|model\.yaml)$#', $url, $matches)) {
            return new MockResponse('', ['http_code' => 404]);
        }

        [, $version, $model, $file] = $matches;
        $version = '' === $version ? '0.1.0' : $version;

        return new MockResponse('schema.json' === $file
            ? json_encode(['$schemaVersion' => $version], \JSON_THROW_ON_ERROR)
            : \sprintf("%s:\n  description: %s %s\n  properties:\n    name:\n      type: string\n  required: [id]\n", $model, $model, $version));
    }

    private static function source(string $id, string $model, string $contextUrl): SourceInterface
    {
        $definition = new Definition(
            id: $id,
            title: $id,
            description: '',
            publisher: '',
            contact: '',
            landingPage: '',
            accessUrl: 'https://example.com/'.$id,
            dataType: DataType::GeoJSON,
            mediaType: 'application/json',
            crs: 'EPSG:4326',
            model: $model,
            contextUrl: $contextUrl,
            updateFrequency: '',
            licence: null,
            omittedFields: [],
            dataset: $id,
            datasetTitle: $id,
        );

        return new class($definition) implements SourceInterface {
            public function __construct(
                public Definition $definition,
            ) {
            }

            public function createNgsiEntity(array $data, Wgs84Transformer $transformer): ?NgsiEntity
            {
                return null;
            }

            public function toArray(): array
            {
                return $this->definition->toArray();
            }

            /**
             * @return array<string, mixed>
             */
            public function jsonSerialize(): array
            {
                return $this->toArray();
            }

            public function __toString(): string
            {
                return $this->definition->id;
            }
        };
    }
}
