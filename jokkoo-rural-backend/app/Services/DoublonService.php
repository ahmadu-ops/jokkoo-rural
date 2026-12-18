<?php

namespace App\Services;

use App\Models\HistoriqueStatut;
use App\Models\Signalement;
use App\Models\SignalementLien;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Rattachement manuel de doublons (un agent confirme). Jamais de fusion silencieuse : tout est
 * historisé et annulable. La détection automatique par règle (phase 5) réutilisera lier().
 */
class DoublonService
{
    /** Le dossier $enfant devient un doublon de $parent. @throws ValidationException */
    public function lier(Signalement $enfant, ?Signalement $parent, ?User $confirmePar, string $methode = 'regle'): void
    {
        $erreur = match (true) {
            $parent === null => 'Signalement parent introuvable.',
            $parent->code === $enfant->code => 'Un signalement ne peut pas être rattaché à lui-même.',
            $parent->type !== $enfant->type || $parent->equipement !== $enfant->equipement => 'Les deux signalements doivent avoir le même type et le même équipement.',
            $parent->code_village !== $enfant->code_village => 'Les deux signalements doivent concerner le même village.',
            $enfant->statut === 'REGLE' || $parent->statut === 'REGLE' => 'Un dossier réglé ne peut pas être rattaché.',
            SignalementLien::where('code_enfant', $enfant->code)->exists() => 'Ce signalement est déjà rattaché à un autre dossier.',
            SignalementLien::where('code_enfant', $parent->code)->exists() => 'Le dossier parent est lui-même rattaché à un autre dossier.',
            SignalementLien::where('code_parent', $enfant->code)->exists() => 'Ce signalement a déjà des doublons rattachés.',
            default => null,
        };
        if ($erreur !== null) {
            throw ValidationException::withMessages(['code_parent' => [$erreur]]);
        }

        DB::transaction(function () use ($enfant, $parent, $confirmePar, $methode) {
            SignalementLien::create([
                'code_parent' => $parent->code,
                'code_enfant' => $enfant->code,
                'methode' => $methode,
                'confirme_par' => $confirmePar?->id,
            ]);
            $parent->increment('nb_signalements', (int) $enfant->nb_signalements);

            $acteur = $confirmePar?->email ?? 'systeme';
            HistoriqueStatut::create(['code_signalement' => $enfant->code, 'acteur' => $acteur, 'action' => 'lien',
                'ancien_statut' => $enfant->statut, 'nouveau_statut' => $enfant->statut, 'commentaire' => "Rattaché à {$parent->code} (doublon)"]);
            HistoriqueStatut::create(['code_signalement' => $parent->code, 'acteur' => $acteur, 'action' => 'lien',
                'ancien_statut' => $parent->statut, 'nouveau_statut' => $parent->statut, 'commentaire' => "Doublon rattaché : {$enfant->code}"]);
        });
    }

    /** Annule le rattachement : le dossier redevient autonome. @throws ValidationException */
    public function delier(Signalement $enfant, ?User $par): void
    {
        $lien = SignalementLien::where('code_enfant', $enfant->code)->first();
        if (! $lien) {
            throw ValidationException::withMessages(['code' => ["Ce signalement n'est rattaché à aucun autre."]]);
        }

        DB::transaction(function () use ($enfant, $lien, $par) {
            $parent = Signalement::find($lien->code_parent);
            $lien->delete();
            if ($parent) {
                $parent->nb_signalements = max(1, (int) $parent->nb_signalements - (int) $enfant->nb_signalements);
                $parent->save();
            }

            $acteur = $par?->email ?? 'systeme';
            HistoriqueStatut::create(['code_signalement' => $enfant->code, 'acteur' => $acteur, 'action' => 'delien',
                'ancien_statut' => $enfant->statut, 'nouveau_statut' => $enfant->statut, 'commentaire' => "Détaché de {$lien->code_parent}"]);
            if ($parent) {
                HistoriqueStatut::create(['code_signalement' => $parent->code, 'acteur' => $acteur, 'action' => 'delien',
                    'ancien_statut' => $parent->statut, 'nouveau_statut' => $parent->statut, 'commentaire' => "Doublon détaché : {$enfant->code}"]);
            }
        });
    }
}
