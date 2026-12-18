<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

/** Temps de démo : DEMO_TIME_SCALE = nombre de minutes que dure « 1 jour » (vide = temps réel). */
final class Temps
{
    public static function minutesParJour(): float
    {
        $s = config('jokkoo.demo_time_scale');

        return $s ? (float) $s : 1440.0;
    }

    public static function minutes(float|int $jours): float
    {
        return $jours * self::minutesParJour();
    }

    /**
     * Point de départ du temps accéléré (posé par demo:reset ; à défaut, au premier passage du planificateur).
     * Un dossier vieillit à partir de max(sa réception, ce point) : en démo accélérée, les anciens dossiers
     * ne s'escaladent donc pas tous d'un coup. Null en temps réel.
     */
    public static function debutDemo(): ?Carbon
    {
        if (! config('jokkoo.demo_time_scale')) {
            return null;
        }

        return Carbon::createFromTimestamp(Cache::rememberForever('jokkoo.demo_t0', fn () => now()->timestamp));
    }

    public static function reinitialiserDebutDemo(): void
    {
        Cache::forever('jokkoo.demo_t0', now()->timestamp);
    }
}
