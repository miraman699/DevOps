<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Calls the internal Python/Flask inference microservice over the Docker network.
 */
final class HttpMlClient implements MlClientInterface
{
    public function __construct(private readonly string $baseUrl, private readonly int $timeoutSeconds = 10)
    {
    }

    public function predict(array $features): array
    {
        return $this->request('POST', '/predict', $features);
    }

    public function health(): array
    {
        return $this->request('GET', '/health');
    }

    /**
     * @param array<string, int|float>|null $payload
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, ?array $payload = null): array
    {
        $ch = curl_init(rtrim($this->baseUrl, '/') . $path);
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_TIMEOUT => $this->timeoutSeconds,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
        ];
        if ($payload !== null) {
            $options[CURLOPT_POSTFIELDS] = (string) json_encode($payload);
        }
        curl_setopt_array($ch, $options);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if (!is_string($body) || $status === 0) {
            throw new MlServiceException('ML service unreachable: ' . $error);
        }
        $data = json_decode($body, true);
        if (!is_array($data)) {
            throw new MlServiceException('ML service returned invalid JSON');
        }
        if ($status >= 400) {
            throw new MlServiceException('ML service error ' . $status . ': ' . (string) ($data['error'] ?? 'unknown'));
        }

        return $data;
    }
}
