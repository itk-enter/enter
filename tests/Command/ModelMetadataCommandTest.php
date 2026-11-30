<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\ModelMetadata\MetadataOverrides;
use App\ModelMetadata\MetadataStore;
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
 * GitHub has the tags PublicToilet/v0.0.1 to v0.0.3 and Bench/v0.0.1. The
 * data sets use PublicToilet 0.0.2 and Bench 0.0.1.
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

    public function testItWritesAFileForEachTagAndTellsWhichDataSetsAreBehind(): void
    {
        $tester = $this->command();

        $this->assertSame(Command::SUCCESS, $tester->execute([]));

        $display = preg_replace('/\s+/', ' ', $tester->getDisplay());
        $this->assertStringContainsString('Wrote the metadata of PublicToilet 0.0.3.', $display);
        $this->assertStringContainsString('Wrote the metadata of PublicToilet 0.0.1.', $display);
        $this->assertStringContainsString('Wrote the metadata of Bench 0.0.1.', $display);
        $this->assertStringContainsString('use PublicToilet 0.0.2. The newest version is 0.0.3: findtoilet-public-toilet', $display);
        $this->assertStringContainsString('ParkingSpot has no version in its context URL, so it has no metadata.', $display);

        $store = new MetadataStore($this->directory);
        $this->assertSame(['Bench' => ['0.0.1'], 'PublicToilet' => ['0.0.3', '0.0.2', '0.0.1']], $store->all());
        $this->assertSame('PublicToilet 0.0.3', $store->read('PublicToilet', '0.0.3')['description'] ?? null);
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
        $store->write('PublicToilet', '0.0.2', ['model' => 'PublicToilet', 'version' => '0.0.2', 'required' => [], 'attributes' => []]);
        $tester = $this->command(new MetadataOverrides(['PublicToilet' => ['omit' => ['missing']]]));

        $this->assertSame(Command::FAILURE, $tester->execute(['--check' => true]));

        $display = preg_replace('/\s+/', ' ', $tester->getDisplay());
        $this->assertStringContainsString('Bench 0.0.1 has no metadata file', $display);
        $this->assertStringContainsString('The metadata file of PublicToilet 0.0.2 is not up to date.', $display);
        $this->assertStringContainsString('PublicToilet@0.0.2 has no attribute "missing" to omit.', $display);
        $this->assertFalse($store->has('Bench', '0.0.1'));
    }

    private function command(?MetadataOverrides $overrides = null): CommandTester
    {
        self::ensureKernelShutdown();
        $kernel = self::bootKernel();
        $container = static::getContainer();
        $container->set(ModelRepository::class, new ModelRepository(new MockHttpClient($this->gitHub(...))));
        $container->set(MetadataStore::class, new MetadataStore($this->directory));
        if (null !== $overrides) {
            $container->set(MetadataOverrides::class, $overrides);
        }

        return new CommandTester(new Application($kernel)->find('app:model:metadata'));
    }

    private function gitHub(string $method, string $url): MockResponse
    {
        if (str_starts_with($url, 'https://api.github.com/')) {
            return new MockResponse(json_encode([
                ['name' => 'PublicToilet/v0.0.3'],
                ['name' => 'PublicToilet/v0.0.2'],
                ['name' => 'PublicToilet/v0.0.1'],
                ['name' => 'Bench/v0.0.1'],
            ], \JSON_THROW_ON_ERROR));
        }

        if (1 === preg_match('#/(\w+)/v([\d.]+)/.+/model\.yaml$#', $url, $matches)) {
            return new MockResponse(\sprintf("%s:\n  description: %s %s\n  properties:\n    name:\n      type: string\n  required: [id]\n", $matches[1], $matches[1], $matches[2]));
        }

        return new MockResponse('', ['http_code' => 404]);
    }
}
