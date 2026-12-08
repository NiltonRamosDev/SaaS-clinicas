<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $checks = [
            'database' => $this->checkDatabase(),
            'cache' => $this->checkCache(),
            'storage' => $this->checkStorage(),
        ];

        $allHealthy = !in_array(false, array_column($checks, 'ok'), true);

        return response()->json([
            'status' => $allHealthy ? 'ok' : 'degraded',
            'timestamp' => now()->toIso8601String(),
            'checks' => $checks,
        ], $allHealthy ? 200 : 503);
    }

    private function checkDatabase(): array
    {
        try {
            DB::select('SELECT 1');
            return ['ok' => true];
        } catch (Throwable) {
            return ['ok' => false, 'error' => 'Database unavailable'];
        }
    }

    private function checkCache(): array
    {
        try {
            $key = 'healthcheck:' . bin2hex(random_bytes(4));
            Cache::put($key, 'ok', 10);
            $ok = Cache::get($key) === 'ok';
            Cache::forget($key);

            return ['ok' => $ok];
        } catch (Throwable) {
            return ['ok' => false, 'error' => 'Cache unavailable'];
        }
    }

    private function checkStorage(): array
    {
        return [
            'ok' => is_writable(storage_path('logs')) && is_writable(storage_path('app')),
        ];
    }
}
