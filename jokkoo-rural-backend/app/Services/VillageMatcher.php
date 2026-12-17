<?php

namespace App\Services;

use App\Support\Texte;
use Illuminate\Support\Facades\DB;

/**
 * Le village d'un signalement vient TOUJOURS du numéro du relais (jamais de l'IA).
 * Si le SMS cite un village, on vérifie par similarité pg_trgm que c'est bien le sien ;
 * s'il en désigne clairement un AUTRE, on signale le doute à un agent.
 */
class VillageMatcher
{
    public const OK = 'ok';
    public const DOUTEUX = 'douteux';

    // Même normalisation que App\Support\Texte, côté PostgreSQL (sans extension unaccent)
    private const SQL_NORMALISE = "trim(regexp_replace(translate(lower(nom_village), 'àâäéèêëîïôöùûüçÀÂÄÉÈÊËÎÏÔÖÙÛÜÇñÑ', 'aaaeeeeiioouuucaaaeeeeiioouuucnn'), '[^a-z0-9]+', ' ', 'g'))";

    public function verifier(?string $villageCite, string $codeVillageRelais): string
    {
        $q = $villageCite === null ? '' : Texte::normaliser($villageCite);
        if ($q === '') {
            return self::OK;   // aucun village cité : rien à vérifier
        }

        $lignes = DB::select('select code, similarity('.self::SQL_NORMALISE.', ?) as score from villages', [$q]);
        $min = (float) config('jokkoo.village_similarite_min');

        $propre = 0.0;
        $autre = 0.0;
        foreach ($lignes as $l) {
            if ($l->code === $codeVillageRelais) {
                $propre = (float) $l->score;
            } else {
                $autre = max($autre, (float) $l->score);
            }
        }

        if ($propre >= $min) {
            return self::OK;       // compatible avec son propre village (ex. "Ndiasse" parmi plusieurs Ndiasse)
        }

        // Un autre village est clairement cité => doute. Texte qui ne ressemble à aucun village : ignoré.
        return $autre >= $min ? self::DOUTEUX : self::OK;
    }
}
