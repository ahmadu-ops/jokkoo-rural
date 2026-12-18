<?php

namespace App\Http;

use App\Exceptions\TransitionInvalide;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Format d'erreur UNIQUE de l'API : {message, code, erreurs?}
 * code : NON_AUTHENTIFIE | INTERDIT | INTROUVABLE | VALIDATION | TRANSITION_INVALIDE | TROP_DE_REQUETES | ERREUR_SERVEUR
 */
final class ErreurApi
{
    public static function reponse(string $message, string $code, int $statut, ?array $erreurs = null): JsonResponse
    {
        return response()->json(array_filter(
            ['message' => $message, 'code' => $code, 'erreurs' => $erreurs],
            fn ($v) => $v !== null
        ), $statut);
    }

    public static function depuis(Throwable $e): JsonResponse
    {
        if ($e instanceof ValidationException) {
            return self::reponse('Les données fournies sont invalides', 'VALIDATION', 422, $e->errors());
        }
        if ($e instanceof TransitionInvalide) {
            return self::reponse($e->getMessage(), 'TRANSITION_INVALIDE', 422);
        }
        if ($e instanceof AuthenticationException) {
            return self::reponse('Non authentifié', 'NON_AUTHENTIFIE', 401);
        }
        if ($e instanceof HttpExceptionInterface) {
            $statut = $e->getStatusCode();
            $message = $e->getMessage();

            return match (true) {
                $statut === 401 => self::reponse('Non authentifié', 'NON_AUTHENTIFIE', 401),
                $statut === 403 => self::reponse(
                    $message === '' || str_contains($message, 'unauthorized') ? 'Action non autorisée pour votre rôle' : $message,
                    'INTERDIT', 403
                ),
                // Message générique : on ne laisse pas fuiter les détails internes ("No query results for model...")
                $statut === 404 => self::reponse(
                    $message === '' || str_contains($message, 'No query results') || str_contains($message, 'could not be found') ? 'Ressource introuvable' : $message,
                    'INTROUVABLE', 404
                ),
                $statut === 429 => self::reponse('Trop de requêtes, réessayez dans une minute', 'TROP_DE_REQUETES', 429),
                default => self::reponse($message !== '' ? $message : 'Requête invalide', 'ERREUR_SERVEUR', $statut),
            };
        }

        return self::reponse(
            config('app.debug') ? $e->getMessage() : 'Erreur interne du serveur',
            'ERREUR_SERVEUR',
            500
        );
    }
}
