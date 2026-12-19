<?php

declare(strict_types=1);

namespace App;

use App\Http\Cors;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use App\Repository\PredictionRepository;
use App\Repository\RecordRepository;
use App\Service\AuthService;
use App\Service\FeatureSchema;
use App\Service\HttpMlClient;
use App\Service\MlClientInterface;
use App\Service\MlServiceException;
use App\Service\PredictionValidator;
use InvalidArgumentException;
use PDO;
use Throwable;

/**
 * Application kernel: wires services and declares the REST API routes.
 */
final class Kernel
{
    public const VERSION = '1.0.0';

    private Router $router;
    private AuthService $auth;
    private RecordRepository $records;
    private PredictionRepository $predictions;
    private PredictionValidator $validator;

    public function __construct(PDO $pdo, private readonly MlClientInterface $ml, private readonly Cors $cors)
    {
        $this->auth = new AuthService($pdo, (int) (getenv('TOKEN_TTL_SECONDS') ?: 86400));
        $this->records = new RecordRepository($pdo);
        $this->predictions = new PredictionRepository($pdo);
        $this->validator = new PredictionValidator();
        $this->router = new Router();
        $this->routes();
    }

    public static function fromEnvironment(): self
    {
        $pdo = Database::connect((string) (getenv('DB_PATH') ?: dirname(__DIR__) . '/var/app.sqlite'));
        $kernel = new self(
            $pdo,
            new HttpMlClient((string) (getenv('ML_SERVICE_URL') ?: 'http://ml-service:5000')),
            new Cors((string) (getenv('CORS_ALLOWED_ORIGINS') ?: 'http://localhost:4200')),
        );
        $kernel->records->seedFromCsv((string) (getenv('SEED_CSV') ?: dirname(__DIR__) . '/data/seed_records.csv'));

        return $kernel;
    }

    public function recordRepository(): RecordRepository
    {
        return $this->records;
    }

    public function handle(Request $request): Response
    {
        if ($this->cors->isPreflight($request)) {
            return $this->cors->apply($request, Response::noContent());
        }
        try {
            $response = $this->router->dispatch($request);
        } catch (Throwable $e) {
            error_log((string) $e);
            $response = Response::error('Internal server error', 500);
        }

        return $this->cors->apply($request, $response->withHeader('X-Backend', 'php/' . PHP_VERSION));
    }

    private function routes(): void
    {
        $r = $this->router;

        $r->add('GET', '/api/health', function (): Response {
            try {
                $ml = $this->ml->health();
                $mlStatus = ['status' => $ml['status'] ?? 'unknown', 'model' => $ml['model'] ?? null, 'version' => $ml['version'] ?? null];
            } catch (MlServiceException $e) {
                $mlStatus = ['status' => 'down', 'error' => $e->getMessage()];
            }

            return Response::json([
                'status' => 'ok',
                'service' => 'backend-php',
                'version' => self::VERSION,
                'php' => PHP_VERSION,
                'records' => $this->records->count(),
                'features' => count(FeatureSchema::all()),
                'ml_service' => $mlStatus,
            ]);
        });

        $r->add('GET', '/api/features', fn (): Response => Response::json([
            'features' => FeatureSchema::all(),
            'continuous' => FeatureSchema::CONTINUOUS,
            'classes' => FeatureSchema::CLASS_NAMES,
            'wilderness' => FeatureSchema::WILDERNESS_NAMES,
        ]));

        $r->add('POST', '/api/auth/register', function (Request $req): Response {
            $body = $req->json() ?? [];
            try {
                $result = $this->auth->register((string) ($body['name'] ?? ''), (string) ($body['email'] ?? ''), (string) ($body['password'] ?? ''));
            } catch (InvalidArgumentException $e) {
                return Response::error($e->getMessage(), $e->getMessage() === 'Email is already registered' ? 409 : 422);
            }

            return Response::json($result, 201);
        });

        $r->add('POST', '/api/auth/login', function (Request $req): Response {
            $body = $req->json() ?? [];
            $result = $this->auth->login((string) ($body['email'] ?? ''), (string) ($body['password'] ?? ''));

            return $result === null ? Response::error('Invalid email or password', 401) : Response::json($result);
        });

        $r->add('GET', '/api/auth/me', function (Request $req): Response {
            $user = $this->auth->userForToken($req->bearerToken());

            return $user === null ? Response::error('Unauthorized', 401) : Response::json(['user' => $user]);
        });

        $r->add('GET', '/api/records', function (Request $req): Response {
            $page = max(1, (int) ($req->query['page'] ?? 1));
            $limit = min(100, max(1, (int) ($req->query['limit'] ?? 20)));
            $cover = isset($req->query['cover_type']) && $req->query['cover_type'] !== '' ? (int) $req->query['cover_type'] : null;

            return Response::json([
                'data' => $this->records->list($page, $limit, $cover),
                'page' => $page,
                'limit' => $limit,
                'total' => $this->records->count($cover),
            ]);
        });

        $r->add('GET', '/api/records/{id}', function (Request $req, array $p): Response {
            $record = $this->records->find((int) $p['id']);

            return $record === null ? Response::error('Record not found', 404) : Response::json($record);
        });

        $r->add('POST', '/api/predict', function (Request $req): Response {
            $user = $this->auth->userForToken($req->bearerToken());
            if ($user === null) {
                return Response::error('Unauthorized: log in to submit predictions', 401);
            }
            $body = $req->json();
            if ($body === null) {
                return Response::error('Expected a JSON object', 400);
            }
            $recordId = isset($body['record_id']) ? (int) $body['record_id'] : null;
            $input = isset($body['features']) && is_array($body['features']) ? $body['features'] : $body;
            unset($input['record_id']);
            [$features, $errors] = $this->validator->validate($input);
            if ($errors !== []) {
                return Response::error('Input validation failed', 422, $errors);
            }
            try {
                $result = $this->ml->predict($features);
            } catch (MlServiceException $e) {
                return Response::error('ML inference service unavailable', 502, $e->getMessage());
            }
            $id = $this->predictions->save((int) $user['id'], $recordId, $features, $result);
            $truth = $recordId !== null ? $this->records->find($recordId) : null;

            return Response::json([
                'prediction_id' => $id,
                'record_id' => $recordId,
                'true_class' => $truth['cover_type'] ?? null,
                'correct' => $truth === null ? null : ((int) $truth['cover_type'] === (int) ($result['predicted_class'] ?? 0)),
                'result' => $result,
            ], 201);
        });

        $r->add('GET', '/api/predictions', function (Request $req): Response {
            $user = $this->auth->userForToken($req->bearerToken());

            return $user === null
                ? Response::error('Unauthorized', 401)
                : Response::json(['data' => $this->predictions->forUser((int) $user['id'])]);
        });

        $r->add('GET', '/api/predictions/{id}', function (Request $req, array $p): Response {
            $user = $this->auth->userForToken($req->bearerToken());
            if ($user === null) {
                return Response::error('Unauthorized', 401);
            }
            $found = $this->predictions->find((int) $user['id'], (int) $p['id']);

            return $found === null ? Response::error('Prediction not found', 404) : Response::json($found);
        });

        $r->add('GET', '/api/stats', fn (): Response => Response::json([
            'records' => $this->records->count(),
            'predictions' => $this->predictions->total(),
        ]));
    }
}
