<?php

namespace App\Providers;

use App\Models\User;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        config(['database.connections.mysql.engine' => 'InnoDB']);

        // Se quita la documentación única (/docs/api) y se publica una por versión.
        Scramble::ignoreDefaultRoutes();

        foreach (['v1' => '1.0.0', 'v2' => '2.0.0'] as $version => $numero) {
            Scramble::registerApi($version, [
                'api_path' => "api/{$version}",
                'info' => ['version' => $numero],
            ])
                ->routes(fn (Route $route) => Str::startsWith($route->uri, "api/{$version}"))
                ->expose(ui: "docs/{$version}", document: "docs/{$version}.json")
                ->afterOpenApiGenerated(function (OpenApi $openApi) {
                    $openApi->secure(SecurityScheme::http('bearer'));
                });
        }
    }

    public function boot(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by(strtolower((string) $request->input('email')).'|'.$request->ip());
        });

        // Permite ver la documentación de la API también en producción.
        Gate::define('viewApiDocs', fn (?User $user = null) => true);
    }
}