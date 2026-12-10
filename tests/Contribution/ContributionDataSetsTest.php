<?php

declare(strict_types=1);

namespace App\Tests\Contribution;

use App\Contribution\ContributionDataSet;
use App\Contribution\ContributionDataSets;
use App\Source\ModelContext;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;

/**
 * Tests the data sets that ContributionDataSets makes from the config of the
 * clients.
 */
class ContributionDataSetsTest extends TestCase
{
    public function testEachClientHasOneDataSetForEachModel(): void
    {
        $dataSets = self::dataSets();

        $this->assertSame(
            [
                'contrib:park-app:Bench',
                'contrib:park-app:OffStreetParking',
                'contrib:park-app:OnStreetParking',
                'contrib:park-app:ParkingSpot',
                'contrib:park-app:PublicToilet',
                'contrib:tour-guide:Bench',
                'contrib:tour-guide:OffStreetParking',
                'contrib:tour-guide:OnStreetParking',
                'contrib:tour-guide:ParkingSpot',
                'contrib:tour-guide:PublicToilet',
            ],
            array_map(static fn (ContributionDataSet $dataSet): string => $dataSet->id, $dataSets->all()),
        );

        $toilets = $dataSets->find('contrib:park-app:PublicToilet');
        $this->assertNotNull($toilets);
        $this->assertSame('park-app', $toilets->client);
        $this->assertSame('contrib:park-app', $toilets->dataset);
        $this->assertSame('PublicToilet', $toilets->model);
        $this->assertSame(ModelContext::PUBLIC_TOILET, $toilets->contextUrl);
        $this->assertSame('https://creativecommons.org/publicdomain/zero/1.0/', $toilets->licence);
        $this->assertStringStartsWith('https://github.com/', (string) $toilets->modelUrl());
        $this->assertNull($dataSets->find('contrib:museum:Bench'));
    }

    public function testItGivesTheDataSetsOfSomeModels(): void
    {
        $this->assertSame(
            ['contrib:park-app:Bench', 'contrib:tour-guide:Bench'],
            array_map(static fn (ContributionDataSet $dataSet): string => $dataSet->id, self::dataSets()->ofModels(['Bench'])),
        );
        $this->assertSame([], self::dataSets()->ofModels(['Kiosk']));
    }

    public function testADataSetIsAnItemOfSourcesJson(): void
    {
        $this->assertSame([
            'id' => 'contrib:tour-guide:Bench',
            'title' => 'Tour guide',
            'publisher' => 'Some museum',
            'contact' => null,
            'model' => 'Bench',
            'context_url' => ModelContext::BENCH,
            'licence' => null,
            'contribution' => ['client' => 'tour-guide'],
            'dataset' => ['id' => 'contrib:tour-guide', 'title' => 'Tour guide'],
        ], self::dataSets()->find('contrib:tour-guide:Bench')?->toArray());
    }

    public function testWithoutAConfigThereAreNoDataSets(): void
    {
        $this->assertSame([], new ContributionDataSets()->all());
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('wrongConfigs')]
    public function testItRefusesAConfigThatDoesNotFit(array $config, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage($message);

        new ContributionDataSets($config);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function wrongConfigs(): iterable
    {
        yield 'a capital letter in the id' => [['Park-App' => ['title' => 'Park app', 'publisher' => 'P']], 'The id of each client must have only small letters, digits and hyphens'];
        yield 'an underscore in the id' => [['park_app' => ['title' => 'Park app', 'publisher' => 'P']], 'The id of each client must have only small letters, digits and hyphens'];
        yield 'no title' => [['park-app' => ['publisher' => 'P']], 'The child config "title" under "contribution_clients.park-app" must be configured'];
        yield 'a key that the config does not have' => [['park-app' => ['title' => 'Park app', 'publisher' => 'P', 'models' => ['Bench']]], 'Unrecognized option "models" under "contribution_clients.park-app"'];
    }

    private static function dataSets(): ContributionDataSets
    {
        return new ContributionDataSets([
            'tour-guide' => ['title' => 'Tour guide', 'publisher' => 'Some museum'],
            'park-app' => [
                'title' => 'Park app',
                'publisher' => 'Some municipality',
                'contact' => 'parks@example.com',
                'licence' => 'https://creativecommons.org/publicdomain/zero/1.0/',
            ],
        ]);
    }
}
