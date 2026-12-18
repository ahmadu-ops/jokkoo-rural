<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

/** Résumé d'un signalement (liste). Naissance/décès : `detail_masque` = true sauf pour l'agent d'état civil. */
class SignalementResource extends JsonResource
{
    protected function masque($request): bool
    {
        return $this->resource->estEtatCivil() && ! $request->user()->peutVoirDetailEtatCivil();
    }

    public function toArray($request): array
    {
        $s = $this->resource;

        return [
            'code' => $s->code,
            'type' => $s->type,
            'type_libelle' => $s->typeRef?->libelle,
            'equipement' => $s->equipement,
            'code_village' => $s->code_village,
            'village' => $s->village?->nom_village,
            'canal' => $s->canal,
            'statut' => $s->statut,
            'nb_signalements' => (int) $s->nb_signalements,
            'date_reception' => $s->date_reception?->toIso8601String(),
            'date_rappel' => $s->date_rappel?->toIso8601String(),
            'date_remontee' => $s->date_remontee?->toIso8601String(),
            'date_reglement' => $s->date_reglement?->toIso8601String(),
            'id_responsable' => $s->id_responsable,
            'responsable_fonction' => $s->responsable?->fonction,
            'lu_par' => $s->lu_par,
            'detail_masque' => $this->masque($request),
            'message_vocal' => $s->message_vocal_ref !== null,
        ];
    }
}
