<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Signalement extends ModeleTable
{
    protected $table = 'signalements';
    protected $primaryKey = 'code';          // P-0001, N-0001, D-0001

    protected $casts = [
        'nb_signalements' => 'integer',
        'relais_verifie' => 'boolean',
        'date_reception' => 'datetime',
        'date_rappel' => 'datetime',
        'date_remontee' => 'datetime',
        'date_reglement' => 'datetime',
    ];

    /** Naissance ou décès : PRÉ-DÉCLARATION soumise à la confidentialité (détail réservé à l'agent d'état civil). */
    public function estEtatCivil(): bool
    {
        return in_array($this->type, ['NAI', 'DEC'], true);
    }

    /** Dossiers qu'un utilisateur a le droit de voir (cloisonnement par rôle). */
    public function scopeVisiblePar(\Illuminate\Database\Eloquent\Builder $q, User $user): \Illuminate\Database\Eloquent\Builder
    {
        return $user->voitTousLesDossiers()
            ? $q
            : $q->where('signalements.id_responsable', $user->id_responsable ?? '__aucun__');
    }

    public function village(): BelongsTo
    {
        return $this->belongsTo(Village::class, 'code_village', 'code');
    }

    public function relais(): BelongsTo
    {
        return $this->belongsTo(Relais::class, 'id_relais', 'id_relais');
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Responsable::class, 'id_responsable', 'id_responsable');
    }

    // Noms "...Ref" car `type`, `statut` et `canal` sont déjà des colonnes.
    public function typeRef(): BelongsTo
    {
        return $this->belongsTo(TypeSignalement::class, 'type', 'code');
    }

    public function statutRef(): BelongsTo
    {
        return $this->belongsTo(Statut::class, 'statut', 'code');
    }

    public function canalRef(): BelongsTo
    {
        return $this->belongsTo(Canal::class, 'canal', 'code');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'code_signalement', 'code');
    }

    public function historique(): HasMany
    {
        return $this->hasMany(HistoriqueStatut::class, 'code_signalement', 'code')->orderBy('created_at')->orderBy('id');
    }

    public function analyses(): HasMany
    {
        return $this->hasMany(AnalyseIa::class, 'code_signalement', 'code');
    }

    /** Signalements rattachés à celui-ci (doublons). */
    public function liensEnfants(): HasMany
    {
        return $this->hasMany(SignalementLien::class, 'code_parent', 'code');
    }
}
