<?php

declare(strict_types=1);

namespace App\Tests\Contribution;

use App\Command\ContributionKeyCommand;
use App\Contribution\ContributionClient;
use App\Contribution\ContributionClients;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Dotenv\Dotenv;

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

    public function testTheCommandShowsTheVariableWithTheNewHash(): void
    {
        $tester = self::command();

        $this->assertSame(Command::SUCCESS, $tester->execute(['client' => 'enter-maps']));
        $this->assertSame(1, preg_match('/Hash\s+(\S+)/', $tester->getDisplay(), $hash));
        $this->assertSame(1, preg_match("/^APP_CONTRIBUTION_CLIENTS='(.*?)'$/ms", $tester->getDisplay(), $variable));
        $this->assertSame(
            ['enter-maps' => ['title' => 'Enter maps', 'publisher' => 'Aarhus Kommune', 'key_hash' => $hash[1]]],
            json_decode($variable[1], true),
        );
    }

    public function testTheVariableKeepsTheOtherClientsAndHasNoSingleQuote(): void
    {
        $config = [
            'park-app' => ['title' => "Kim's park app", 'publisher' => 'Some municipality', 'key_hash' => ContributionClient::hash('the-key-of-park-app')],
            'tour-guide' => ['title' => 'Tour guide', 'publisher' => 'Some museum'],
        ];
        $output = new BufferedOutput();
        $command = new ContributionKeyCommand(new ContributionClients($config), json_encode($config, \JSON_THROW_ON_ERROR));

        $this->assertSame(Command::SUCCESS, $command(new SymfonyStyle(new ArrayInput([]), $output), 'tour-guide'));
        $this->assertSame(1, preg_match("/^APP_CONTRIBUTION_CLIENTS='([^']*)'$/m", $output->fetch(), $variable));
        $this->assertStringContainsString('Kim\\u0027s park app', $variable[1]);
        $values = new Dotenv()->parse('APP_CONTRIBUTION_CLIENTS=\''.$variable[1].'\'');
        $clients = json_decode($values['APP_CONTRIBUTION_CLIENTS'], true);
        $this->assertIsArray($clients);
        $this->assertSame($config['park-app'], $clients['park-app']);
        $this->assertSame(['park-app', 'tour-guide'], array_map(static fn (ContributionClient $client): string => $client->id, new ContributionClients($clients)->all()));
        $this->assertNotNull(new ContributionClients($clients)->find('tour-guide')?->keyHash);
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
