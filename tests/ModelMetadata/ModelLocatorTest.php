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

    public function testItGivesTheFilesOfTheModel(): void
    {
        $location = new ModelLocator(['Kiosk' => self::KIOSK])->locate('Kiosk', self::KIOSK['context']);

        $this->assertSame('Kiosk', $location->model);
        $this->assertSame([
            'ref' => 'Kiosk/v1.2.3',
            'context' => 'https://example.com/models/Kiosk/v1.2.3/context.jsonld',
            'schema' => 'https://example.com/models/Kiosk/v1.2.3/Kiosk/schema.json',
            'model' => 'https://example.com/models/Kiosk/v1.2.3/Kiosk/model.yaml',
        ], $location->source());
    }

    public function testItRefusesAContextThatIsNotTheContextOfTheModel(): void
    {
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('The context URL of Kiosk is not its context in ModelContext: https://example.com/models/Kiosk/v1.0.0/context.jsonld');

        new ModelLocator(['Kiosk' => self::KIOSK])->locate('Kiosk', 'https://example.com/models/Kiosk/v1.0.0/context.jsonld');
    }

    public function testItRefusesAModelThatIsNotInModelContext(): void
    {
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('Unknown is not in ModelContext::MODELS.');

        new ModelLocator(['Kiosk' => self::KIOSK])->locate('Unknown', self::KIOSK['context']);
    }

    public function testItRefusesARefThatCanChange(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The ref "main" of Kiosk can change.');

        new ModelLocator(['Kiosk' => [...self::KIOSK, 'ref' => 'main']]);
    }

    public function testEachRefInModelContextCannotChange(): void
    {
        $locator = new ModelLocator();

        foreach (ModelContext::MODELS as $model => $files) {
            $this->assertSame($files['ref'], $locator->locate($model, $files['context'])->ref);
        }
    }
}
