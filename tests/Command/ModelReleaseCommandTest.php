<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\ModelMetadata\MetadataBuilder;
use App\ModelMetadata\MetadataRelease;
use App\ModelMetadata\MetadataStore;
use App\ModelMetadata\ModelRepository;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Tests app:model:release and MetadataRelease with a temporary directory for
 * the metadata and a temporary copy of config/packages/release.yaml.
 */
class ModelReleaseCommandTest extends KernelTestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/model-release-'.bin2hex(random_bytes(4));
        new Filesystem()->dumpFile($this->directory.'/release.yaml', "parameters:\n    app.release: ~\n");
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
        parent::tearDown();
    }

    public function testItWritesTheIndexOfTheReleaseAndLatestAndTheRelease(): void
    {
        $tester = $this->command(build: true);

        $this->assertSame(Command::SUCCESS, $tester->execute(['release' => '1.2.0']));

        $store = $this->store();
        $unreleased = $store->index(MetadataStore::UNRELEASED);
        $this->assertNotSame([], $unreleased);
        $this->assertSame($unreleased, $store->index('releases/1.2.0'));
        $this->assertSame($unreleased, $store->index(MetadataRelease::LATEST));
        $this->assertStringEqualsFile($this->directory.'/release.yaml', "parameters:\n    app.release: '1.2.0'\n");
        $this->assertStringContainsString('The metadata of release 1.2.0 is in models/releases/1.2.0.json.', $tester->getDisplay());
        $this->assertSame([], $this->release('1.2.0')->check());
    }

    public function testItRefusesANameThatIsNotARelease(): void
    {
        $tester = $this->command(build: true);

        $this->assertSame(Command::FAILURE, $tester->execute(['release' => '../1.2.0']));
        $this->assertStringContainsString('"../1.2.0" is not the name of a release.', $tester->getDisplay());
    }

    public function testItRefusesAReleaseIfTheMetadataDoesNotFitTheCode(): void
    {
        $tester = $this->command(build: false);

        $this->assertSame(Command::FAILURE, $tester->execute(['release' => '1.2.0']));
        $this->assertStringContainsString('is not up to date.', $tester->getDisplay());
        $this->assertSame([], $this->store()->index('releases/1.2.0'));
    }

    public function testTheCheckFailsIfTheReleaseHasNotTheMetadataOfTheCode(): void
    {
        $this->command(build: true);

        $this->assertSame([], $this->release(null)->check());
        $this->assertSame([
            'models/releases/1.2.0.json is not models/unreleased.json. Run task models:release.',
            'models/latest.json is not models/unreleased.json. Run task models:release.',
        ], $this->release('1.2.0')->check());
    }

    /**
     * @param bool $build true to write the metadata of the data sets first, with a fake GitHub
     */
    private function command(bool $build): CommandTester
    {
        self::ensureKernelShutdown();
        $kernel = self::bootKernel();
        $container = static::getContainer();
        $container->set(ModelRepository::class, new ModelRepository(new MockHttpClient(self::gitHub(...))));
        $container->set(MetadataStore::class, $this->store());
        if ($build) {
            $this->assertSame([], $container->get(MetadataBuilder::class)->build(new NullLogger()));
        }
        $container->set(MetadataRelease::class, $this->release(null));

        return new CommandTester(new Application($kernel)->find('app:model:release'));
    }

    private function release(?string $release): MetadataRelease
    {
        return new MetadataRelease(static::getContainer()->get(MetadataBuilder::class), $this->store(), $this->directory.'/release.yaml', $release, new NullLogger());
    }

    private function store(): MetadataStore
    {
        return new MetadataStore($this->directory.'/models', new MockClock('2026-12-01 12:00'));
    }

    private static function gitHub(string $method, string $url): MockResponse
    {
        preg_match('#/(\w+)/(schema\.json|model\.yaml)$#', $url, $matches);

        return new MockResponse('schema.json' === $matches[2]
            ? '{"$schemaVersion": "1.0.0"}'
            : \sprintf("%s:\n  properties:\n    name:\n      type: string\n", $matches[1]));
    }
}
