<?php

declare(strict_types=1);

namespace App\Tests;

use App\Database;
use App\Http\Cors;
use App\Http\Request;
use App\Http\Response;
use App\Kernel;
use PHPUnit\Framework\TestCase;

final class ApiTest extends TestCase
{
    private Kernel $kernel;
    private FakeMlClient $ml;

    protected function setUp(): void
    {
        $this->ml = new FakeMlClient();
        $this->kernel = new Kernel(Database::connect(':memory:'), $this->ml, new Cors('http://localhost:4200'));
        $this->kernel->recordRepository()->seedFromCsv(dirname(__DIR__) . '/data/seed_records.csv');
    }

    /**
     * @param array<string, mixed>|null $body
     */
    private function call(string $method, string $path, ?array $body = null, ?string $token = null, array $query = [], array $headers = []): Response
    {
        if ($token !== null) {
            $headers['authorization'] = 'Bearer ' . $token;
        }

        return $this->kernel->handle(new Request($method, $path, $query, $headers, $body === null ? '' : (string) json_encode($body)));
    }

    private function registerToken(string $email = 'aman@example.com'): string
    {
        $res = $this->call('POST', '/api/auth/register', ['name' => 'Aman', 'email' => $email, 'password' => 'secret-pass']);
        self::assertSame(201, $res->status, $res->body);

        return (string) $res->data()['token'];
    }

    public function testHealthReportsMlStatus(): void
    {
        $res = $this->call('GET', '/api/health');
        self::assertSame(200, $res->status);
        self::assertSame('ok', $res->data()['status']);
        self::assertSame('ok', $res->data()['ml_service']['status']);
        self::assertSame(54, $res->data()['features']);
    }

    public function testHealthDegradesWhenMlIsDown(): void
    {
        $this->ml->down = true;
        $res = $this->call('GET', '/api/health');
        self::assertSame(200, $res->status);
        self::assertSame('down', $res->data()['ml_service']['status']);
    }

    public function testRegisterLoginAndMe(): void
    {
        $token = $this->registerToken();
        self::assertSame(64, strlen($token));
        $login = $this->call('POST', '/api/auth/login', ['email' => 'AMAN@example.com', 'password' => 'secret-pass']);
        self::assertSame(200, $login->status);
        $me = $this->call('GET', '/api/auth/me', null, (string) $login->data()['token']);
        self::assertSame('aman@example.com', $me->data()['user']['email']);
    }

    public function testRegisterRejectsDuplicatesAndWeakPasswords(): void
    {
        $this->registerToken();
        self::assertSame(409, $this->call('POST', '/api/auth/register', ['name' => 'A', 'email' => 'aman@example.com', 'password' => 'secret-pass'])->status);
        self::assertSame(422, $this->call('POST', '/api/auth/register', ['name' => 'B', 'email' => 'b@example.com', 'password' => 'short'])->status);
        self::assertSame(422, $this->call('POST', '/api/auth/register', ['name' => 'C', 'email' => 'not-an-email', 'password' => 'secret-pass'])->status);
    }

    public function testLoginRejectsWrongPassword(): void
    {
        $this->registerToken();
        self::assertSame(401, $this->call('POST', '/api/auth/login', ['email' => 'aman@example.com', 'password' => 'wrong-pass'])->status);
        self::assertSame(401, $this->call('GET', '/api/auth/me', null, 'bogus')->status);
    }

    public function testRecordCatalogListingFilteringAndDetail(): void
    {
        $list = $this->call('GET', '/api/records', null, null, ['limit' => '5']);
        self::assertSame(200, $list->status);
        self::assertCount(5, $list->data()['data']);
        self::assertGreaterThanOrEqual(140, $list->data()['total']);

        $filtered = $this->call('GET', '/api/records', null, null, ['cover_type' => '7', 'limit' => '100']);
        foreach ($filtered->data()['data'] as $rec) {
            self::assertSame(7, $rec['cover_type']);
        }

        $id = $list->data()['data'][0]['id'];
        $detail = $this->call('GET', "/api/records/$id");
        self::assertSame(200, $detail->status);
        self::assertCount(54, $detail->data()['features']);
        self::assertSame(404, $this->call('GET', '/api/records/999999999')->status);
    }

    public function testPredictRequiresAuth(): void
    {
        self::assertSame(401, $this->call('POST', '/api/predict', ['Elevation' => 1])->status);
    }

    public function testPredictValidatesInput(): void
    {
        $token = $this->registerToken();
        $res = $this->call('POST', '/api/predict', ['features' => ['Elevation' => 'high']], $token);
        self::assertSame(422, $res->status);
        self::assertNotEmpty($res->data()['detail']);
        self::assertSame([], $this->ml->calls);
    }

    public function testPredictFromRecordStoresResultHistory(): void
    {
        $token = $this->registerToken();
        $list = $this->call('GET', '/api/records', null, null, ['limit' => '1']);
        $record = $this->call('GET', '/api/records/' . $list->data()['data'][0]['id'])->data();

        $res = $this->call('POST', '/api/predict', ['record_id' => $record['id'], 'features' => $record['features']], $token);
        self::assertSame(201, $res->status, $res->body);
        self::assertSame($record['cover_type'], $res->data()['true_class']);
        self::assertIsBool($res->data()['correct']);
        self::assertCount(1, $this->ml->calls);

        $history = $this->call('GET', '/api/predictions', null, $token);
        self::assertCount(1, $history->data()['data']);
        $pid = $res->data()['prediction_id'];
        self::assertSame(200, $this->call('GET', "/api/predictions/$pid", null, $token)->status);

        $other = $this->registerToken('other@example.com');
        self::assertSame(404, $this->call('GET', "/api/predictions/$pid", null, $other)->status);
    }

    public function testPredictReturns502WhenMlDown(): void
    {
        $token = $this->registerToken();
        $record = $this->call('GET', '/api/records/' . $this->call('GET', '/api/records')->data()['data'][0]['id'])->data();
        $this->ml->down = true;
        self::assertSame(502, $this->call('POST', '/api/predict', $record['features'], $token)->status);
    }

    public function testCorsHeadersAndPreflight(): void
    {
        $pre = $this->call('OPTIONS', '/api/predict', null, null, [], ['origin' => 'http://localhost:4200']);
        self::assertSame(204, $pre->status);
        self::assertSame('http://localhost:4200', $pre->headers['Access-Control-Allow-Origin']);

        $evil = $this->call('GET', '/api/health', null, null, [], ['origin' => 'http://evil.test']);
        self::assertArrayNotHasKey('Access-Control-Allow-Origin', $evil->headers);
    }

    public function testUnknownRouteAndMethod(): void
    {
        self::assertSame(404, $this->call('GET', '/api/nope')->status);
        self::assertSame(405, $this->call('DELETE', '/api/records')->status);
    }
}
