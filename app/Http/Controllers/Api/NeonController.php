<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\GeminiService;
use App\Services\NeonAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

class NeonController extends Controller
{
    public function __construct(
        protected NeonAuthService $neonAuth,
        protected GeminiService $aiService,
    ) {}

    /**
     * End-to-end health check for all wired Neon services.
     */
    public function health(): JsonResponse
    {
        $results = [];

        // 1. Lakebase Postgres
        try {
            $row = DB::selectOne('SELECT current_database() AS database, NOW()::text AS server_time');
            $results['postgres'] = [
                'ok' => true,
                'database' => $row->database ?? null,
                'server_time' => $row->server_time ?? null,
            ];
        } catch (\Throwable $e) {
            $results['postgres'] = ['ok' => false, 'error' => $e->getMessage()];
        }

        // 2. Neon Auth (JWKS + Base URL)
        try {
            $jwks = $this->neonAuth->getJwks();
            $results['auth'] = [
                'ok' => isset($jwks['keys']),
                'base_url' => config('services.neon_auth.base_url'),
                'jwks_keys_count' => count($jwks['keys'] ?? []),
            ];
        } catch (\Throwable $e) {
            $results['auth'] = ['ok' => false, 'error' => $e->getMessage()];
        }

        // 3. Neon AI Gateway
        try {
            $models = $this->aiService->listGatewayModels();
            $data = $models['data'] ?? [];
            $enabled = array_values(array_filter($data, fn ($m) => ($m['enabled'] ?? false) === true));
            $results['ai_gateway'] = [
                'ok' => is_array($data) && count($data) > 0,
                'base_url' => config('services.neon_ai_gateway.base_url'),
                'models_listed' => count($data),
                'models_enabled' => count($enabled),
            ];
        } catch (\Throwable $e) {
            $results['ai_gateway'] = ['ok' => false, 'error' => $e->getMessage()];
        }

        // 4. Neon Object Storage (S3)
        try {
            $key = 'health-checks/ping-'.time().'.txt';
            Storage::disk('s3')->put($key, 'neon-storage-ok');
            $readBack = Storage::disk('s3')->get($key);
            Storage::disk('s3')->delete($key);
            $results['object_storage'] = [
                'ok' => $readBack === 'neon-storage-ok',
                'bucket' => config('filesystems.disks.s3.bucket'),
                'endpoint' => config('filesystems.disks.s3.endpoint'),
            ];
        } catch (\Throwable $e) {
            $results['object_storage'] = ['ok' => false, 'error' => $e->getMessage()];
        }

        // 5. Neon Functions
        try {
            $fnUrl = $this->functionUrl('hello');
            $res = Http::timeout(10)->get($fnUrl);
            $results['functions'] = [
                'ok' => $res->successful() && ($res->json('ok') === true),
                'url' => $fnUrl,
                'response' => $res->json() ?? $res->body(),
            ];
        } catch (\Throwable $e) {
            $results['functions'] = ['ok' => false, 'error' => $e->getMessage()];
        }

        // 6. Neon Realtime (seal capability)
        try {
            $sealed = $this->sealSql('SELECT id, title, authors, isbn FROM books ORDER BY id DESC LIMIT 10');
            $results['realtime'] = [
                'ok' => isset($sealed['token']) || isset($sealed['capability']) || is_array($sealed),
                'url' => config('services.neon_realtime.url'),
                'sealed_keys' => array_keys($sealed),
            ];
        } catch (\Throwable $e) {
            $results['realtime'] = ['ok' => false, 'error' => $e->getMessage()];
        }

        return response()->json([
            'ok' => collect($results)->every(fn ($item) => ($item['ok'] ?? false) === true),
            'branch' => env('NEON_BRANCH'),
            'branch_id' => env('NEON_BRANCH_ID'),
            'services' => $results,
        ]);
    }

    /**
     * Seal a live SQL query for Neon Realtime clients.
     */
    public function sealBooksQuery(): JsonResponse
    {
        $sealed = $this->sealSql('SELECT id, category_id, title, authors, isbn, created_at, updated_at FROM books ORDER BY id DESC LIMIT 50');

        return response()->json($sealed);
    }

    /**
     * Upload a file to Neon Object Storage (uploads bucket).
     */
    public function uploadObject(Request $request): JsonResponse
    {
        $request->validate([
            'path' => 'required|string|max:255',
            'content' => 'required|string',
        ]);

        $path = ltrim((string) $request->input('path'), '/');
        Storage::disk('s3')->put($path, (string) $request->input('content'));
        $url = Storage::disk('s3')->temporaryUrl($path, now()->addMinutes(15));

        return response()->json([
            'ok' => true,
            'bucket' => config('filesystems.disks.s3.bucket'),
            'path' => $path,
            'presigned_url' => $url,
        ], 201);
    }

    /**
     * Fetch Neon Auth JWKS.
     */
    public function jwks(): JsonResponse
    {
        return response()->json($this->neonAuth->getJwks());
    }

    /**
     * Verify a Neon Auth JWT.
     */
    public function verifyAuthToken(Request $request): JsonResponse
    {
        $request->validate(['token' => 'required|string']);

        try {
            $claims = $this->neonAuth->verifyJwt((string) $request->input('token'));

            return response()->json(['valid' => true, 'claims' => $claims]);
        } catch (\Throwable $e) {
            return response()->json(['valid' => false, 'error' => $e->getMessage()], 401);
        }
    }

    /**
     * List models from Neon AI Gateway.
     */
    public function aiModels(): JsonResponse
    {
        return response()->json($this->aiService->listGatewayModels());
    }

    protected function functionUrl(string $slug): string
    {
        $branchId = (string) config('services.neon_functions.branch_id');
        $suffix = ltrim((string) config('services.neon_functions.host_suffix'), '.');

        return "https://{$branchId}-{$slug}.{$suffix}";
    }

    /**
     * @param  array<int, mixed>  $params
     * @return array<string, mixed>
     */
    protected function sealSql(string $sql, array $params = []): array
    {
        $payload = json_encode(['sql' => $sql, 'params' => $params], JSON_THROW_ON_ERROR);
        $result = Process::path(base_path())
            ->env([
                'DATABASE_URL' => (string) env('DATABASE_URL'),
                'NEON_REALTIME_SECRET' => (string) config('services.neon_realtime.secret'),
            ])
            ->run(['node', 'scripts/seal-realtime.mjs', $payload]);

        if (! $result->successful()) {
            throw new \RuntimeException('Failed to seal Neon Realtime query: '.$result->errorOutput());
        }

        return json_decode($result->output(), true, 512, JSON_THROW_ON_ERROR);
    }
}
