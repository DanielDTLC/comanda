<?php

namespace App\Providers;

use App\Mail\GoogleScriptTransport;
use App\Support\QueryStats;
use App\Support\Tenant;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Console\ServeCommand;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\Mailer\Bridge\Brevo\Transport\BrevoApiTransport;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(QueryStats::class);
        $this->app->scoped(Tenant::class);
        $this->app->bind(HttpClientInterface::class, fn () => HttpClient::create(['timeout' => 15]));

        // "artisan serve" limpia el entorno; sin esto el servidor no cargaria php-local/delivery.ini
        ServeCommand::$passthroughVariables[] = 'PHP_INI_SCAN_DIR';
    }

    public function boot(): void
    {
        // Fuera de produccion, una consulta N+1 o un atributo inexistente es un error, no una lentitud oculta.
        Model::shouldBeStrict(! $this->app->isProduction());

        TrustProxies::at(config('delivery.trusted_proxies'));

        // Correo por HTTPS: varios alojamientos, como Railway, bloquean SMTP
        Mail::extend('google', fn () => new GoogleScriptTransport);
        Mail::extend('brevo', fn () => new BrevoApiTransport((string) config('services.brevo.key'), $this->app->make(HttpClientInterface::class)));

        DB::listen(function (QueryExecuted $query) {
            $stats = app(QueryStats::class);
            $stats->count++;
            $stats->ms += $query->time;
            if ($query->time > 200) {
                Log::warning('Consulta lenta', ['ms' => $query->time, 'sql' => $query->sql]);
            }
        });

        RateLimiter::for('api', fn (Request $r) => Limit::perMinute(120)->by($r->user()?->id ?: $r->ip()));
        RateLimiter::for('orders', fn (Request $r) => Limit::perMinute(10)->by('orders:'.$r->user()->id));
        RateLimiter::for('login', fn (Request $r) => [
            Limit::perMinute(5)->by('login:'.strtolower((string) $r->input('email')).'|'.$r->ip()),
            Limit::perMinute(30)->by('login:'.$r->ip()),
        ]);

        Gate::define('viewApiDocs', fn ($user = null) => (bool) config('delivery.public_docs'));
        Scramble::configure()->withDocumentTransformers(
            fn (OpenApi $api) => $api->secure(SecurityScheme::http('bearer'))
        );
    }
}
