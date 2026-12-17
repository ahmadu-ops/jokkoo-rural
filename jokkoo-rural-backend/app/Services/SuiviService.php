<?php

namespace App\Services;

use App\Models\Relais;
use App\Models\Signalement;

/**
 * Réponse de suivi d'un dossier. Le statut vient UNIQUEMENT de la base, jamais d'une IA.
 * Un relais ne voit que les dossiers de son village ; sinon "introuvable" (on ne révèle pas l'existence).
 * Réutilisé par la commande SMS « SUIVI P-0001 » (phase 3).
 */
class SuiviService
{
    public function __construct(private Textes $textes)
    {
    }

    public function reponse(?Relais $relais, string $code): string
    {
        $s = Signalement::with('statutRef')->find(strtoupper(trim($code)));

        if (! $s || ! $relais || $s->code_village !== $relais->code_village) {
            return $this->textes->t('suivi_introuvable');
        }

        $date = match ($s->statut) {
            'REGLE' => $s->date_reglement,
            'REMONTE' => $s->date_remontee,
            'RAPPELE' => $s->date_rappel,
            default => $s->date_reception,
        } ?? $s->date_reception;

        return $this->textes->t('suivi_statut', [
            'code' => $s->code,
            'statut' => $s->statutRef?->libelle ?? $s->statut,
            'date' => $date->format('d/m/Y'),
        ]);
    }
}
