<?php

declare(strict_types=1);

namespace App\Http;

final class Router
{
    /** @var array<int, array{string, string, callable(Request, array<string, string>): Response}> */
    private array $routes = [];

    /**
     * @param callable(Request, array<string, string>): Response $handler
     */
    public function add(string $method, string $pattern, callable $handler): void
    {
        $regex = '#^' . preg_replace('#\{([a-z_]+)\}#', '(?P<$1>[^/]+)', $pattern) . '$#';
        $this->routes[] = [strtoupper($method), $regex, $handler];
    }

    public function dispatch(Request $request): Response
    {
        $path = rtrim($request->path, '/') ?: '/';
        $methodAllowed = false;
        foreach ($this->routes as [$method, $regex, $handler]) {
            if (preg_match($regex, $path, $matches) !== 1) {
                continue;
            }
            if ($method !== $request->method) {
                $methodAllowed = true;
                continue;
            }
            $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);

            return $handler($request, array_map('strval', $params));
        }

        return $methodAllowed
            ? Response::error('Method not allowed', 405)
            : Response::error('Route not found', 404, $path);
    }
}
