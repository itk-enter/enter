<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Command\ContributionClientsCommand;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Tests app:contribution:clients with the clients of .env.test, and with
 * values of APP_CONTRIBUTION_CLIENTS that are not valid.
 */
class ContributionClientsCommandTest extends KernelTestCase
{
    public function testItShowsTheClientsOfTheEnvVariable(): void
    {
        $result = self::runCommand('app:contribution:clients');

        $this->assertCommandIsSuccessful($result);
        $this->assertMatchesRegularExpression('/ enter-maps +Enter maps +Aarhus Kommune +- +- +yes /', $result->getDisplay());
        $this->assertStringContainsString('It has 1 client.', $result->getDisplay());
    }

    public function testNoClientsIsValid(): void
    {
        [$status, $display] = self::check('{}');

        $this->assertSame(Command::SUCCESS, $status);
        $this->assertStringContainsString('It has no clients.', $display);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function notValid(): iterable
    {
        yield 'not JSON' => ['{"enter-maps": {', 'is not valid JSON'];
        yield 'not an object' => ['"enter-maps"', 'must be a JSON object'];
        yield 'no publisher' => ['{"enter-maps": {"title": "Enter maps"}}', '"publisher"'];
        yield 'a key hash that is not SHA-256' => ['{"enter-maps": {"title": "Enter maps", "publisher": "Aarhus Kommune", "key_hash": "secret"}}', 'SHA-256 hash'];
        yield 'an id with a colon' => ['{"enter:maps": {"title": "Enter maps", "publisher": "Aarhus Kommune"}}', 'only small letters'];
    }

    #[DataProvider('notValid')]
    public function testAValueThatIsNotValidIsAnError(string $json, string $message): void
    {
        [$status, $display] = self::check($json);

        $this->assertSame(Command::FAILURE, $status);
        $this->assertStringContainsString($message, preg_replace('/\s+/', ' ', $display) ?? '');
    }

    /**
     * Runs the command with a value of the env variable.
     *
     * @return array{int, string} the status and the output
     */
    private static function check(string $json): array
    {
        $output = new BufferedOutput();
        $status = new ContributionClientsCommand($json)(new SymfonyStyle(new ArrayInput([]), $output));

        return [$status, $output->fetch()];
    }
}
