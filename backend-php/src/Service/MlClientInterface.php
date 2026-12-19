<?php

declare(strict_types=1);

namespace App\Service;

interface MlClientInterface
{
    /**
     * @param array<string, int|float> $features
     * @return array<string, mixed>
     */
    public function predict(array $features): array;

    /**
     * @return array<string, mixed>
     */
    public function health(): array;
}
