<?php

namespace App\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Recharge les 48 signalements de démo (CSV fourni) en décalant TOUTES leurs dates
 * pour que la plus récente soit "il y a 1 heure". Les écarts entre dates sont conservés
 * (rappel à +2 j, remontée à +5 j...), donc le scheduler ne relance pas tout d'un coup.
 * Vide aussi messages, historique_statuts, analyses_ia, sessions_menu (et les liens de doublons).
 */
class DemoReset extends Command
{
    protected $signature = 'demo:reset';
    protected $description = 'Recharge les signalements de démo avec des dates relatives à aujourd\'hui';

    private const COLONNES_DATES = ['date_reception', 'date_rappel', 'date_remontee', 'date_reglement'];

    public function handle(): int
    {
        if (config('jokkoo.mode') === 'prod') {
            $this->error('Refusé : JOKKOO_MODE=prod. demo:reset est réservé à la démo.');
            return self::FAILURE;
        }

        $fichier = config('jokkoo.demo_csv');
        if (! is_readable($fichier)) {
            $this->error("CSV de démo introuvable : $fichier");
            return self::FAILURE;
        }

        $lignes = $this->lireCsv($fichier);
        if ($lignes === []) {
            $this->error('CSV de démo vide.');
            return self::FAILURE;
        }

        // Date la plus récente, toutes colonnes confondues = point d'ancrage
        $plusRecente = 0;
        foreach ($lignes as $l) {
            foreach (self::COLONNES_DATES as $c) {
                if ($l[$c] !== null) {
                    $plusRecente = max($plusRecente, Carbon::parse($l[$c])->timestamp);
                }
            }
        }
        $decalage = now()->subHour()->timestamp - $plusRecente;   // en secondes

        DB::transaction(function () use ($lignes, $decalage) {
            // Ordre : tables qui dépendent de signalements/messages d'abord
            foreach (['signalement_liens', 'analyses_ia', 'messages_a_verifier', 'historique_statuts', 'sessions_menu', 'messages', 'signalements'] as $table) {
                DB::table($table)->delete();
            }

            foreach ($lignes as &$l) {
                foreach (self::COLONNES_DATES as $c) {
                    if ($l[$c] !== null) {
                        $l[$c] = Carbon::parse($l[$c])->addSeconds($decalage)->format('Y-m-d H:i:s');
                    }
                }
            }
            unset($l);

            foreach (array_chunk($lignes, 100) as $lot) {
                DB::table('signalements')->insert($lot);
            }
        });

        \App\Support\Temps::reinitialiserDebutDemo();   // départ du temps accéléré (DEMO_TIME_SCALE)
        $jours = round($decalage / 86400, 1);
        $this->info(count($lignes)." signalements rechargés (dates décalées de {$jours} jours).");
        $this->line('Vidés : messages, messages_a_verifier, historique_statuts, analyses_ia, sessions_menu, signalement_liens.');

        return self::SUCCESS;
    }

    /** Lit le CSV (séparateur ;) ; chaîne vide => null ; nb_signalements => entier. */
    private function lireCsv(string $fichier): array
    {
        $h = fopen($fichier, 'r');
        $entetes = fgetcsv($h, 0, ';');
        $lignes = [];
        while (($v = fgetcsv($h, 0, ';')) !== false) {
            if ($v === [null]) {
                continue;   // ligne vide
            }
            $l = array_combine($entetes, $v);
            foreach ($l as $k => $val) {
                $l[$k] = ($val === '' ? null : $val);
            }
            $l['nb_signalements'] = (int) ($l['nb_signalements'] ?? 1);
            $lignes[] = $l;
        }
        fclose($h);

        return $lignes;
    }
}
