<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Protège webhooks et routes du simulateur : en-tête X-Webhook-Secret (comparaison à temps constant). */
class VerifierSecretWebhook
{
    public function handle(Request $request, Closure $next): Response
    {
        $attendu = (string) config('jokkoo.webhook_secret');
        $recu = (string) $request->header('X-Webhook-Secret', '');

        // Secret non configuré => on refuse tout (jamais d'accès ouvert par oubli)
        if ($attendu === '' || ! hash_equals($attendu, $recu)) {
            return response()->json(['message' => 'Secret de webhook invalide.', 'code' => 'NON_AUTHENTIFIE'], 401);
        }

        return $next($request);
    }
}
