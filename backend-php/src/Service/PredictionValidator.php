<?php

declare(strict_types=1);

namespace App\Service;

final class PredictionValidator
{
    /**
     * Validate a 54-feature payload and return the normalised numeric vector.
     *
     * @param array<string, mixed> $input
     * @return array{0: array<string, int|float>, 1: list<string>} [features, errors]
     */
    public function validate(array $input): array
    {
        $errors = [];
        $clean = [];
        foreach (FeatureSchema::all() as $name) {
            if (!array_key_exists($name, $input)) {
                $errors[] = "Missing feature: $name";
                continue;
            }
            if (!is_numeric($input[$name])) {
                $errors[] = "Feature $name must be numeric";
                continue;
            }
            $clean[$name] = $input[$name] + 0;
        }
        foreach (array_keys($input) as $key) {
            if (!in_array($key, FeatureSchema::all(), true)) {
                $errors[] = "Unknown feature: $key";
            }
        }
        if ($errors !== []) {
            return [$clean, $errors];
        }
        foreach (FeatureSchema::CONTINUOUS as $name => [$min, $max]) {
            if ($clean[$name] < $min || $clean[$name] > $max) {
                $errors[] = "Feature $name must be between $min and $max";
            }
        }
        foreach (['wilderness' => FeatureSchema::wilderness(), 'soil' => FeatureSchema::soil()] as $group => $names) {
            $sum = 0;
            foreach ($names as $name) {
                if (!in_array($clean[$name], [0, 1], true)) {
                    $errors[] = "Feature $name must be 0 or 1";
                }
                $sum += $clean[$name];
            }
            if ($sum !== 1) {
                $errors[] = "Exactly one $group indicator must be set to 1";
            }
        }

        return [$clean, $errors];
    }
}
