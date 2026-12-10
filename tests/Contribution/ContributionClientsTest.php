<?php

declare(strict_types=1);

namespace App\Tests\Contribution;

use App\Contribution\ContributionClient;
use App\Contribution\ContributionClients;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Tests the clients, their keys, and the command app:contribution:key.
 */
class ContributionClientsTest extends KernelTestCase
{
    public function testItFindsAClientByItsKey(): void
    {
        $clients = self::clients();

        $this->assertSame('park-app', $clients->findByKey('the-key-of-park-app')?->id);
        $this->assertNull($clients->findByKey('another-key'));
        $this->assertSame(['park-app', 'tour-guide'], array_map(static fn (ContributionClient $client): string => $client->id, $clients->all()));
    }

    public function testAClientWithoutAKeyAcceptsNoKey(): void
    {
        $tourGuide = self::clients()->find('tour-guide');

        $this->assertNotNull($tourGuide);
        $this->assertNull($tourGuide->keyHash);
        $this->assertFalse($tourGuide->hasKey(''));
    }

    public function testAnEmptyKeyHashIsNoKey(): void
    {
        $this->assertNull(new ContributionClients(['park-app' => ['title' => 'Park app', 'publisher' => 'P', 'key_hash' => '']])->find('park-app')?->keyHash);
    }

    public function testItRefusesAKeyHashThatIsNotSha256(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('The key hash must be a SHA-256 hash with 64 small hexadecimal digits.');

        new ContributionClients(['park-app' => ['title' => 'Park app', 'publisher' => 'P', 'key_hash' => 'the-key-of-park-app']]);
    }

    public function testTheCommandMakesAKeyAndItsHash(): void
    {
        $tester = self::command();

        $this->assertSame(Command::SUCCESS, $tester->execute(['client' => 'enter-maps']));
        $this->assertSame(1, preg_match('/Key\s+(\S+)/', $tester->getDisplay(), $key));
        $this->assertSame(1, preg_match('/Hash\s+(\S+)/', $tester->getDisplay(), $hash));
        $this->assertSame(64, \strlen($key[1]));
        $this->assertSame(ContributionClient::hash($key[1]), $hash[1]);
        $this->assertStringContainsString('The command does not show it again.', $tester->getDisplay());
    }

    public function testTheCommandRefusesAClientThatDoesNotExist(): void
    {
        $tester = self::command();

        $this->assertSame(Command::FAILURE, $tester->execute(['client' => 'kiosk-app']));
        $this->assertStringContainsString('No client has the id "kiosk-app". The clients are: enter-maps.', preg_replace('/\s+/', ' ', $tester->getDisplay()));
    }

    private static function clients(): ContributionClients
    {
        return new ContributionClients([
            'tour-guide' => ['title' => 'Tour guide', 'publisher' => 'Some museum'],
            'park-app' => ['title' => 'Park app', 'publisher' => 'Some municipality', 'key_hash' => ContributionClient::hash('the-key-of-park-app')],
        ]);
    }

    private static function command(): CommandTester
    {
        return new CommandTester(new Application(self::bootKernel())->find('app:contribution:key'));
    }
}
