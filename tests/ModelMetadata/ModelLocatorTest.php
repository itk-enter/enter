<?php

declare(strict_types=1);

namespace App\Tests\ModelMetadata;

use App\ModelMetadata\ModelLocator;
use App\Source\ModelContext;
use PHPUnit\Framework\TestCase;

class ModelLocatorTest extends TestCase
{
    private const array KIOSK = [
        'ref' => 'Kiosk/v1.2.3',
        'context' => 'https://example.com/models/Kiosk/v1.2.3/context.jsonld',
        'folder' => 'https://example.com/models/Kiosk/v1.2.3/Kiosk',
    ];

    public function testItGivesTheFilesOfEachModelSortedByModel(): void
    {
        $locations = new ModelLocator(['Stall' => [...self::KIOSK, 'ref' => 'Stall/v2.0.0'], 'Kiosk' => self::KIOSK])->locations();

        $this->assertSame(['Kiosk', 'Stall'], array_keys($locations));
        $this->assertSame('Kiosk', $locations['Kiosk']->model);
        $this->assertSame([
            'ref' => 'Kiosk/v1.2.3',
            'context' => 'https://example.com/models/Kiosk/v1.2.3/context.jsonld',
            'schema' => 'https://example.com/models/Kiosk/v1.2.3/Kiosk/schema.json',
            'model' => 'https://example.com/models/Kiosk/v1.2.3/Kiosk/model.yaml',
        ], $locations['Kiosk']->source());
    }

    public function testItRefusesARefThatCanChange(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The ref "main" of Kiosk can change.');

        new ModelLocator(['Kiosk' => [...self::KIOSK, 'ref' => 'main']]);
    }

    public function testItGivesEachModelInModelContext(): void
    {
        $locations = new ModelLocator()->locations();

        foreach (ModelContext::MODELS as $model => $files) {
            $this->assertSame($files['ref'], $locations[$model]->ref);
            $this->assertSame($files['context'], $locations[$model]->contextUrl);
        }
    }
}
