<?php

declare(strict_types=1);

namespace App\Service;

final class FeatureSchema
{
    public const CONTINUOUS = [
        'Elevation' => [1500, 4500],
        'Aspect' => [0, 360],
        'Slope' => [0, 90],
        'Horizontal_Distance_To_Hydrology' => [0, 2000],
        'Vertical_Distance_To_Hydrology' => [-700, 700],
        'Horizontal_Distance_To_Roadways' => [0, 8000],
        'Hillshade_9am' => [0, 255],
        'Hillshade_Noon' => [0, 255],
        'Hillshade_3pm' => [0, 255],
        'Horizontal_Distance_To_Fire_Points' => [0, 8000],
    ];

    public const CLASS_NAMES = [
        1 => 'Spruce/Fir',
        2 => 'Lodgepole Pine',
        3 => 'Ponderosa Pine',
        4 => 'Cottonwood/Willow',
        5 => 'Aspen',
        6 => 'Douglas-fir',
        7 => 'Krummholz',
    ];

    public const WILDERNESS_NAMES = [
        1 => 'Rawah',
        2 => 'Neota',
        3 => 'Comanche Peak',
        4 => 'Cache la Poudre',
    ];

    /**
     * @return list<string>
     */
    public static function wilderness(): array
    {
        return array_map(static fn (int $i): string => "Wilderness_Area_$i", range(1, 4));
    }

    /**
     * @return list<string>
     */
    public static function soil(): array
    {
        return array_map(static fn (int $i): string => "Soil_Type_$i", range(1, 40));
    }

    /**
     * @return list<string> the 54 model inputs in training order
     */
    public static function all(): array
    {
        return array_merge(array_keys(self::CONTINUOUS), self::wilderness(), self::soil());
    }
}
