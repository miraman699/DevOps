<?php

declare(strict_types=1);

namespace App\Tests;

use App\Service\FeatureSchema;
use App\Service\PredictionValidator;
use PHPUnit\Framework\TestCase;

final class PredictionValidatorTest extends TestCase
{
    /**
     * @return array<string, int>
     */
    private function valid(): array
    {
        $f = array_fill_keys(FeatureSchema::all(), 0);
        $f['Elevation'] = 2900;
        $f['Aspect'] = 120;
        $f['Slope'] = 10;
        $f['Hillshade_9am'] = 220;
        $f['Hillshade_Noon'] = 230;
        $f['Hillshade_3pm'] = 140;
        $f['Wilderness_Area_1'] = 1;
        $f['Soil_Type_29'] = 1;

        return $f;
    }

    public function testValidPayloadPasses(): void
    {
        [$clean, $errors] = (new PredictionValidator())->validate($this->valid());
        self::assertSame([], $errors);
        self::assertCount(54, $clean);
    }

    public function testOneHotGroupsMustHaveExactlyOneFlag(): void
    {
        $f = $this->valid();
        $f['Wilderness_Area_2'] = 1;
        [, $errors] = (new PredictionValidator())->validate($f);
        self::assertContains('Exactly one wilderness indicator must be set to 1', $errors);
    }

    public function testRangeAndUnknownFeatureErrors(): void
    {
        $f = $this->valid();
        $f['Slope'] = 120;
        [, $errors] = (new PredictionValidator())->validate($f);
        self::assertContains('Feature Slope must be between 0 and 90', $errors);

        $f = $this->valid();
        $f['Colour'] = 3;
        [, $errors] = (new PredictionValidator())->validate($f);
        self::assertContains('Unknown feature: Colour', $errors);
    }
}
