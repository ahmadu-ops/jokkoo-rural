<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use App\Http\ErreurApi;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Throwable;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Le CORS est géré par config/cors.php (CORS_ALLOWED_ORIGINS).
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Toute erreur sous /api est rendue en JSON {message, code, erreurs?} (voir App\Http\ErreurApi)
        $exceptions->shouldRenderJsonWhen(fn (Request $request, Throwable $e) => $request->is('api/*') || $request->expectsJson());
        $exceptions->render(function (Throwable $e, Request $request) {
            // HttpResponseException = réponse déjà prête (ex. USSD "END ..." d'une requête invalide) : on n'y touche pas
            return ($request->is('api/*') && ! $e instanceof HttpResponseException) ? ErreurApi::depuis($e) : null;
        });
    })->create();
