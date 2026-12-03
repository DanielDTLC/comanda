<?php

namespace App\Http\Middleware;

use App\Exceptions\BusinessException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        if (! in_array($request->user()->role->value, $roles, true)) {
            throw new BusinessException('ROLE_NOT_ALLOWED', 'Tu rol no tiene acceso a esta función', 403);
        }

        return $next($request);
    }
}
