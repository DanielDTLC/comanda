<?php

use Illuminate\Support\Facades\Route;

// Responde 200 solo cuando docker/web.sh terminó de calentar: hasta entonces Railway no envía clientes.
Route::get('/ready', fn () => response('', is_file('/tmp/ready') ? 200 : 503))->withoutMiddleware('web');

// La interfaz compilada vive en public/app y se sirve desde el mismo origen: un solo arranque y sin CORS.
// Sin el grupo "web" no se crean sesiones ni cookies para entregar un archivo estatico.
Route::get('/{any?}', function () {
    $index = public_path('app/index.html');
    abort_unless(is_file($index), 404, 'Falta compilar la interfaz: npm run build dentro de frontend');

    return response()->file($index, ['Cache-Control' => 'no-cache']);
})->where('any', '^(?!api|docs|up|app/|img/).*$')->withoutMiddleware('web')->name('spa');
