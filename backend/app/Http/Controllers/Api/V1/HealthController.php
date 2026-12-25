<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

class HealthController extends Controller
{
    /**
     * Check application dependencies.
     */
    public function __invoke(): JsonResponse
    {
        $checks = [
            'database' => false,
            'redis' => false,
        ];

        try {
            DB::select('SELECT 1');

            $checks['database'] = true;
        } catch (Throwable $exception) {
            report($exception);
        }

        try {
            Redis::connection()->ping();

            $checks['redis'] = true;
        } catch (Throwable $exception) {
            report($exception);
        }

        $healthy = ! in_array(false, $checks, true);

        return response()->json([
            'success' => $healthy,

            'message' => $healthy
                ? 'All services are healthy.'
                : 'One or more services are unavailable.',

            'data' => [
                'application' => 'PayFlow',
                'status' => $healthy ? 'healthy' : 'degraded',
                'services' => $checks,
            ],
        ], $healthy ? 200 : 503);
    }
}
