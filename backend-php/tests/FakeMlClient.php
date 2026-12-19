<?php

declare(strict_types=1);

namespace App\Tests;

use App\Service\MlClientInterface;
use App\Service\MlServiceException;

final class FakeMlClient implements MlClientInterface
{
    public bool $down = false;
    /** @var list<array<string, int|float>> */
    public array $calls = [];

    public function predict(array $features): array
    {
        if ($this->down) {
            throw new MlServiceException('connection refused');
        }
        $this->calls[] = $features;
        $class = $features['Elevation'] > 3200 ? 7 : ($features['Elevation'] > 2800 ? 1 : 2);

        return [
            'predicted_class' => $class,
            'class_name' => \App\Service\FeatureSchema::CLASS_NAMES[$class],
            'confidence' => 0.9,
            'probabilities' => [0.05, 0.9, 0.01, 0.01, 0.01, 0.01, 0.01],
        ];
    }

    public function health(): array
    {
        if ($this->down) {
            throw new MlServiceException('connection refused');
        }

        return ['status' => 'ok', 'model' => 'fake', 'version' => 'test'];
    }
}
