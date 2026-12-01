<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\ModelMetadata\MetadataOverrides;
use App\ModelMetadata\MetadataStore;
use App\ModelMetadata\ModelLocator;
use App\ModelMetadata\ModelRepository;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Tests app:model:metadata with the data sets of the app, a fake GitHub and a
 * temporary directory for the files.
 *
 * The fake GitHub serves schema.json and model.yaml for each folder. The
 * version in schema.json of a tag is the version in the tag. The version in
 * schema.json at a commit is 0.1.0. The data sets use the tags
 * PublicToilet/v0.0.2 and Bench/v0.0.1, and a commit of the parking models.
 */
class ModelMetadataCommandTest extends KernelTestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/model-metadata-command-'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
        parent::tearDown();
    }

    public function testItWritesAFileForEachFolderAndRefThatTheDataSetsUse(): void
    {
        $tester = $this->command();

        $this->assertSame(Command::SUCCESS, $tester->execute([]));

        $display = preg_replace('/\s+/', ' ', $tester->getDisplay());
        $this->assertStringContainsString('Wrote the metadata of PublicToilet 0.0.2, from PublicToilet/v0.0.2.', $display);
        $this->assertStringContainsString('Wrote the metadata of Bench 0.0.1, from Bench/v0.0.1.', $display);
        $this->assertStringContainsString('Wrote the metadata of ParkingSpot 0.1.0, from be8db6f7ae5a1e015555b787f9abbb5aefb2633b.', $display);

        $store = new MetadataStore($this->directory);
        $this->assertSame([
            'Bench' => ['0.0.1'],
            'OffStreetParking' => ['0.1.0'],
            'OnStreetParking' => ['0.1.0'],
            'ParkingSpot' => ['0.1.0'],
            'PublicToilet' => ['0.0.2'],
        ], $store->all());
        $this->assertSame('PublicToilet 0.0.2', $store->read('PublicToilet', '0.0.2')['description'] ?? null);
    }

    public function testItFailsIfADataSetHasAModelWithoutALocation(): void
    {
        $tester = $this->command(locator: new ModelLocator([
            'Bench' => ['repository' => 'itk-enter/data-models', 'path' => 'dataModel.PointOfInterest/Bench'],
        ]));

        $this->assertSame(Command::FAILURE, $tester->execute([]));

        $display = preg_replace('/\s+/', ' ', $tester->getDisplay());
        $this->assertStringContainsString('Wrote the metadata of Bench 0.0.1', $display);
        $this->assertStringContainsString('PublicToilet has no location in app.model_locations. Data sets: findtoilet-public-toilet,', $display);
    }

    public function testItDoesNotWriteAFileThatExistsExceptWithForce(): void
    {
        $store = new MetadataStore($this->directory);
        $store->write('Bench', '0.0.1', ['kept' => true]);

        $this->command()->execute([]);
        $this->assertSame(['kept' => true], $store->read('Bench', '0.0.1'));

        $this->command()->execute(['--force' => true]);
        $this->assertSame('Bench 0.0.1', new MetadataStore($this->directory)->read('Bench', '0.0.1')['description'] ?? null);
    }

    public function testTheCheckPassesWhenTheFilesAreUpToDate(): void
    {
        $this->command()->execute([]);
        $tester = $this->command();

        $this->assertSame(Command::SUCCESS, $tester->execute(['--check' => true]));
        $this->assertStringContainsString('The metadata files are up to date.', $tester->getDisplay());
    }

    public function testTheCheckFailsWhenAFileIsMissingOrNotUpToDateOrTheConfigDoesNotFit(): void
    {
        $store = new MetadataStore($this->directory);
        $store->write('PublicToilet', '0.0.2', [
            'model' => 'PublicToilet',
            'version' => '0.0.2',
            'source' => ['repository' => 'itk-enter/data-models', 'path' => 'dataModel.PointOfInterest/PublicToilet', 'ref' => 'PublicToilet/v0.0.2'],
            'required' => [],
            'attributes' => [],
        ]);
        $tester = $this->command(new MetadataOverrides(['PublicToilet' => ['omit' => ['missing']]]));

        $this->assertSame(Command::FAILURE, $tester->execute(['--check' => true]));

        $display = preg_replace('/\s+/', ' ', $tester->getDisplay());
        $this->assertStringContainsString('Bench at Bench/v0.0.1 has no metadata file', $display);
        $this->assertStringContainsString('The metadata file of PublicToilet 0.0.2 is not up to date.', $display);
        $this->assertStringContainsString('PublicToilet@0.0.2 has no attribute "missing" to omit.', $display);
        $this->assertFalse($store->has('Bench', '0.0.1'));
    }

    private function command(?MetadataOverrides $overrides = null, ?ModelLocator $locator = null): CommandTester
    {
        self::ensureKernelShutdown();
        $kernel = self::bootKernel();
        $container = static::getContainer();
        $container->set(ModelRepository::class, new ModelRepository(new MockHttpClient($this->gitHub(...))));
        $container->set(MetadataStore::class, new MetadataStore($this->directory));
        if (null !== $overrides) {
            $container->set(MetadataOverrides::class, $overrides);
        }
        if (null !== $locator) {
            $container->set(ModelLocator::class, $locator);
        }

        return new CommandTester(new Application($kernel)->find('app:model:metadata'));
    }

    private function gitHub(string $method, string $url): MockResponse
    {
        if (1 !== preg_match('#^https://raw\.githubusercontent\.com/[^/]+/[^/]+/(?:\w+/v([\d.]+)|[0-9a-f]{40})/(?:.+/)?(\w+)/(schema\.json|model\.yaml)$#', $url, $matches)) {
            return new MockResponse('', ['http_code' => 404]);
        }

        [, $version, $model, $file] = $matches;
        $version = '' === $version ? '0.1.0' : $version;

        return new MockResponse('schema.json' === $file
            ? json_encode(['$schemaVersion' => $version], \JSON_THROW_ON_ERROR)
            : \sprintf("%s:\n  description: %s %s\n  properties:\n    name:\n      type: string\n  required: [id]\n", $model, $model, $version));
    }
}
