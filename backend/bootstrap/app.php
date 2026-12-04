<?php

use App\Http\Middleware\AuditTrail;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\ServerTiming;
use App\Http\Middleware\SetTenant;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(ServerTiming::class);
        $middleware->api(append: ['throttle:api', AuditTrail::class]);
        $middleware->alias(['role' => EnsureRole::class, 'tenant' => SetTenant::class]);
        // Antes de buscar el modelo de la ruta: el de otra sucursal debe responder 404
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: SetTenant::class);
        // API pura: sin sesion responde 401 en lugar de redirigir a una pagina de login inexistente
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
