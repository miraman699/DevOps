<?php

declare(strict_types=1);

namespace App\Http;

/**
 * Cross-Origin Resource Sharing policy driven by the CORS_ALLOWED_ORIGINS env var.
 */
final class Cors
{
    /** @var list<string> */
    private array $origins;

    public function __construct(string $allowedOrigins)
    {
        $this->origins = array_values(array_filter(array_map('trim', explode(',', $allowedOrigins))));
    }

    public function isPreflight(Request $request): bool
    {
        return $request->method === 'OPTIONS';
    }

    public function apply(Request $request, Response $response): Response
    {
        $origin = $request->header('origin');
        if ($origin === null) {
            return $response;
        }
        $allowed = in_array('*', $this->origins, true) ? '*' : (in_array($origin, $this->origins, true) ? $origin : null);
        if ($allowed === null) {
            return $response;
        }

        return $response
            ->withHeader('Access-Control-Allow-Origin', $allowed)
            ->withHeader('Vary', 'Origin')
            ->withHeader('Access-Control-Allow-Methods', 'GET, POST, OPTIONS')
            ->withHeader('Access-Control-Allow-Headers', 'Content-Type, Authorization')
            ->withHeader('Access-Control-Max-Age', '600');
    }
}
