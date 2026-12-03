<?php

namespace App\Http\Middleware;

use App\Support\QueryStats;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Informa cuanto tardo cada parte (se ve en DevTools > Red > Tiempos).
 * boot = arranque del framework, app = logica, db = consultas. Permite saber donde esta la latencia sin adivinar.
 */
class ServerTiming
{
    public function handle(Request $request, Closure $next): Response
    {
        $start = microtime(true);
        $response = $next($request);

        $stats = app(QueryStats::class);
        $boot = defined('LARAVEL_START') ? ($start - LARAVEL_START) * 1000 : 0;

        $response->headers->set('Server-Timing', sprintf(
            'boot;dur=%.1f, app;dur=%.1f, db;dur=%.1f;desc="%d consultas"',
            $boot, (microtime(true) - $start) * 1000, $stats->ms, $stats->count,
        ));

        return $response;
    }
}
