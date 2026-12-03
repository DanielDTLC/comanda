<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\OrderPricing;
use App\Services\PayphoneGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

class HealthController extends Controller
{
    /** Listo para recibir tráfico: comprueba base de datos y caché. (/up solo indica que el proceso vive.) */
    public function __invoke(): JsonResponse
    {
        $checks = [
            'database' => $this->measure(fn () => DB::select('select 1')),
            'cache' => $this->measure(fn () => Cache::put('health', 1, 10)),
        ];
        $ok = ! in_array(false, array_column($checks, 'ok'), true);

        return response()->json([
            'status' => $ok ? 'ready' : 'degraded',
            'demo' => app()->isLocal(),
            'cards' => OrderPricing::acceptsCards(),
            'payphone' => PayphoneGateway::isConfigured(),
            'checks' => $checks,
        ], $ok ? 200 : 503);
    }

    private function measure(callable $check): array
    {
        $start = microtime(true);
        try {
            $check();
            $ok = true;
        } catch (Throwable $e) {
            report($e);
            $ok = false;
        }

        return ['ok' => $ok, 'ms' => round((microtime(true) - $start) * 1000, 1)];
    }
}
