<?php

namespace App\Http\Resources;

use App\Models\Message;
use App\Models\SignalementLien;

/** Détail : historique, messages, liens. Masqué (texte, relais, messages, commentaires) pour l'état civil hors agent d'état civil. */
class SignalementDetailResource extends SignalementResource
{
    public function toArray($request): array
    {
        $s = $this->resource;
        $masque = $this->masque($request);

        $lien = fn (SignalementLien $l, string $code) => [
            'code' => $code,
            'methode' => $l->methode,
            'confirme_par' => $l->confirmePar?->nom,
            'created_at' => $l->created_at?->toIso8601String(),
        ];

        $parent = SignalementLien::with('confirmePar')->where('code_enfant', $s->code)->first();
        $enfants = SignalementLien::with('confirmePar')->where('code_parent', $s->code)->orderBy('id')->get();

        return parent::toArray($request) + [
            'texte' => $masque ? null : $s->texte,
            'relais_verifie' => (bool) $s->relais_verifie,
            'message_vocal_ref' => $masque ? null : $s->message_vocal_ref,
            'relais' => ($masque || ! $s->relais) ? null : [
                'id_relais' => $s->relais->id_relais,
                'nom_relais' => $s->relais->nom_relais,
                'role' => $s->relais->role,
                'telephone' => $s->relais->telephone,
            ],
            'historique' => $s->historique->map(fn ($h) => [
                'acteur' => $h->acteur,
                'action' => $h->action,
                'ancien_statut' => $h->ancien_statut,
                'nouveau_statut' => $h->nouveau_statut,
                'commentaire' => $masque ? null : $h->commentaire,
                'created_at' => $h->created_at?->toIso8601String(),
            ])->values()->all(),
            'messages' => $masque ? [] : Message::where('code_signalement', $s->code)->orderBy('date')->orderBy('id')->get()
                ->map(fn ($m) => ['id' => $m->id, 'date' => $m->date?->toIso8601String(), 'sens' => $m->sens, 'texte' => $m->texte])->all(),
            'liens' => [
                'parent' => $parent ? $lien($parent, $parent->code_parent) : null,
                'enfants' => $enfants->map(fn ($l) => $lien($l, $l->code_enfant))->all(),
            ],
        ];
    }
}
