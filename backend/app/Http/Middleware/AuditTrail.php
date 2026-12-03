<?php

namespace App\Http\Middleware;

use App\Models\AuditLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Registra cada accion que modifica datos (RNF-08). Nunca guarda el cuerpo: puede llevar claves o datos personales. */
class AuditTrail
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    /** Se ejecuta despues de enviar la respuesta: la auditoria no agrega espera al usuario. */
    public function terminate(Request $request, Response $response): void
    {
        if ($request->isMethodSafe()) {
            return;
        }

        AuditLog::create([
            'user_id' => $request->user()?->id,
            'action' => Str::limit($request->route()?->getName() ?? 'unknown', 80, ''),
            'method' => $request->method(),
            'path' => Str::limit($request->path(), 255, ''),
            'status_code' => $response->getStatusCode(),
            'ip' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 255, ''),
        ]);
    }
}
