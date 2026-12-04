<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\ModelMetadata\MetadataStore;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Tests the question of app:model:metadata before it writes. The answer is
 * "no", so the command fetches and writes nothing.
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

    public function testItAsksBeforeItWritesANewFolder(): void
    {
        $tester = $this->command();
        $tester->setInputs(['no']);

        $this->assertSame(Command::SUCCESS, $tester->execute([], ['interactive' => true]));

        $display = preg_replace('/\s+/', ' ', $tester->getDisplay());
        $this->assertStringContainsString('The current metadata version is v7. You are about to write the metadata of v7. Continue?', $display);
        $this->assertStringContainsString('The command wrote nothing.', $display);
        $this->assertSame([], $this->store()->models());
    }

    public function testItAsksBeforeItOverridesAFolder(): void
    {
        $this->store()->write(['model' => 'Bench']);
        $tester = $this->command();
        $tester->setInputs(['no']);

        $tester->execute([], ['interactive' => true]);

        $this->assertStringContainsString('You are about to override the metadata of v7. If v7 is on develop, raise APP_MODELS_VERSION first. Continue?', preg_replace('/\s+/', ' ', $tester->getDisplay()));
        $this->assertSame(['model' => 'Bench'], $this->store()->metadata('Bench'));
    }

    private function command(): CommandTester
    {
        $kernel = self::bootKernel();
        static::getContainer()->set(MetadataStore::class, $this->store());

        return new CommandTester(new Application($kernel)->find('app:model:metadata'));
    }

    private function store(): MetadataStore
    {
        return new MetadataStore($this->directory, 'v7');
    }
}
