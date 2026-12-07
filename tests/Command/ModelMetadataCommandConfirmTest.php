<?php

declare(strict_types=1);

namespace App\Tests\Command;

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
 * Tests the question of app:model:metadata before it writes. The answer is
 * "no", so the command writes nothing.
 *
 * The command reads one model, "Kiosk", from a fake GitHub.
 */
class ModelMetadataCommandConfirmTest extends KernelTestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/model-metadata-confirm-'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
        parent::tearDown();
    }

    public function testItAsksBeforeItWritesANewVersion(): void
    {
        $this->store()->write('v1', ['model' => 'Kiosk', 'n' => 1]);
        $tester = $this->command();
        $tester->setInputs(['no']);

        $this->assertSame(Command::SUCCESS, $tester->execute([], ['interactive' => true]));

        $display = preg_replace('/\s+/', ' ', $tester->getDisplay());
        $this->assertStringContainsString('The newest version is v1. You are about to write the metadata of v2. Continue?', $display);
        $this->assertStringContainsString('The command wrote nothing.', $display);
        $this->assertSame(['v1'], $this->store()->versions());
    }

    public function testItAsksBeforeItWritesTheFirstVersion(): void
    {
        $tester = $this->command();
        $tester->setInputs(['no']);

        $tester->execute([], ['interactive' => true]);

        $this->assertStringContainsString('The newest version is none. You are about to write the metadata of v1. Continue?', preg_replace('/\s+/', ' ', $tester->getDisplay()));
        $this->assertSame([], $this->store()->versions());
    }

    public function testItAsksBeforeItOverridesTheNewestVersion(): void
    {
        $this->store()->write('v1', ['model' => 'Kiosk', 'n' => 1]);
        $tester = $this->command();
        $tester->setInputs(['no']);

        $tester->execute(['--replace' => true], ['interactive' => true]);

        $this->assertStringContainsString('You are about to override the metadata of v1. Continue?', preg_replace('/\s+/', ' ', $tester->getDisplay()));
        $this->assertSame(['model' => 'Kiosk', 'n' => 1], $this->store()->metadata('Kiosk'));
    }

    private function command(): CommandTester
    {
        $kernel = self::bootKernel();
        $container = static::getContainer();
        $container->set(MetadataStore::class, $this->store());
        $container->set(ModelLocator::class, new ModelLocator(['Kiosk' => [
            'ref' => 'Kiosk/v1.0.0',
            'context' => 'https://example.com/Kiosk/v1.0.0/context.jsonld',
            'folder' => 'https://example.com/Kiosk/v1.0.0/Kiosk',
        ]]));
        $container->set(ModelRepository::class, new ModelRepository(new MockHttpClient(static fn (string $method, string $url): MockResponse => match (basename($url)) {
            'context.jsonld' => new MockResponse('{"@context": {"Kiosk": "https://example.com/Kiosk"}}'),
            'schema.json' => new MockResponse('{"$schemaVersion": "1.0.0"}'),
            default => new MockResponse("Kiosk:\n  properties:\n    name:\n      type: string\n  required: [id]\n"),
        })));

        return new CommandTester(new Application($kernel)->find('app:model:metadata'));
    }

    private function store(): MetadataStore
    {
        return new MetadataStore($this->directory);
    }
}
