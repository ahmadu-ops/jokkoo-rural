<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Fournisseur d'IA : pour en changer, écrire une autre classe AiProvider et la brancher ici.
        $this->app->bind(\App\Ai\AiProvider::class, \App\Ai\GeminiProvider::class);
    }

    public function boot(): void
    {
        // PROTECTION : les tables métier (villages, relais, signalements...) viennent du SQL fourni,
        // pas des migrations. migrate:fresh / wipe / refresh / reset les supprimeraient.
        // Pour repartir de zéro : `make fresh` (supprime le volume de la base et recharge le SQL).
        foreach ([
            \Illuminate\Database\Console\Migrations\FreshCommand::class,
            \Illuminate\Database\Console\Migrations\RefreshCommand::class,
            \Illuminate\Database\Console\Migrations\ResetCommand::class,
            \Illuminate\Database\Console\WipeCommand::class,
        ] as $commande) {
            if (class_exists($commande) && method_exists($commande, 'prohibit')) {
                $commande::prohibit();
            }
        }

        // Les ressources JSON uniques sont renvoyées SANS enveloppe {data: ...} (le contrat d'API les veut à plat)
        \Illuminate\Http\Resources\Json\JsonResource::withoutWrapping();

        // Connexion : 10 essais par minute pour un même couple email + IP (anti force brute)
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(10)->by(strtolower((string) $request->input('email')).'|'.$request->ip())
            ->response(fn () => response()->json([
                'message' => 'Trop de requêtes, réessayez dans une minute',
                'code' => 'TROP_DE_REQUETES',
            ], 429)));

        // Limitation de débit des webhooks et du simulateur (par IP) : 300 requêtes / minute.
        RateLimiter::for('webhooks', fn (Request $request) => Limit::perMinute(300)->by($request->ip())
            ->response(fn () => response()->json([
                'message' => 'Trop de requêtes, réessayez dans une minute.',
                'code' => 'TROP_DE_REQUETES',
            ], 429)));
    }
}
