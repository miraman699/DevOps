<?php

declare(strict_types=1);

namespace App\Tests;

use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{
    public function testPathParametersAreExtracted(): void
    {
        $router = new Router();
        $router->add('GET', '/api/items/{id}', fn (Request $r, array $p): Response => Response::json(['id' => $p['id']]));
        $res = $router->dispatch(new Request('GET', '/api/items/42/'));
        self::assertSame(['id' => '42'], $res->data());
    }

    public function testBearerTokenParsing(): void
    {
        $req = new Request('GET', '/', [], ['authorization' => 'Bearer abc123']);
        self::assertSame('abc123', $req->bearerToken());
        self::assertNull((new Request('GET', '/'))->bearerToken());
    }
}
