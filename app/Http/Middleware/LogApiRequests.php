<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class LogApiRequests
{
    public function handle(Request $request, Closure $next): Response
    {
        $inicio = microtime(true);

        // Quién hace la petición: la app móvil envía X-Client; Bruno y el navegador no.
        $cliente = Str::limit(strip_tags((string) $request->header('X-Client', 'otro')), 50, '');

        // Etiqueta en Sentry: permite filtrar los errores que vienen de la app móvil.
        \Sentry\configureScope(fn ($scope) => $scope->setTag('client', $cliente));

        $response = $next($request);

        $status = $response->getStatusCode();

        $nivel = match (true) {
            $status >= 500 => 'error',
            $status >= 400 => 'warning',
            default => 'info',
        };

        Log::log($nivel, 'API request', [
            'method' => $request->method(),
            'path' => $request->path(),
            'status' => $status,
            'duration_ms' => round((microtime(true) - $inicio) * 1000),
            'user_id' => $request->user()?->id,
            'ip' => $request->ip(),
            'client' => $cliente,
        ]);

        return $response;
    }
}