<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/** Agent de la mairie / responsable qui utilise le tableau de bord. */
class User extends Authenticatable
{
    use HasApiTokens, Notifiable;

    public const ROLES = ['admin', 'secretaire', 'agent_etat_civil', 'responsable', 'agent_technique'];

    protected $fillable = ['nom', 'email', 'password', 'role', 'id_responsable'];
    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['password' => 'hashed'];
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Responsable::class, 'id_responsable', 'id_responsable');
    }

    // ----- Droits (une seule source de vérité, utilisée par les policies ET par GET /me) -----

    /** Seul l'agent d'état civil voit le détail des naissances/décès. */
    public function peutVoirDetailEtatCivil(): bool
    {
        return $this->role === 'agent_etat_civil';
    }

    /** Voit TOUS les dossiers (sinon : seulement ceux de son id_responsable). */
    public function voitTousLesDossiers(): bool
    {
        return in_array($this->role, ['admin', 'secretaire', 'agent_technique'], true);
    }

    /** Réaffecter un dossier. */
    public function peutAffecter(): bool
    {
        return $this->voitTousLesDossiers();
    }

    /** Page « À vérifier ». */
    public function peutVoirAVerifier(): bool
    {
        return in_array($this->role, ['admin', 'secretaire', 'agent_technique', 'agent_etat_civil'], true);
    }

    public function peutGererReferentiels(): bool
    {
        return $this->role === 'admin';
    }

    /** Tableau des droits renvoyé par GET /me (pour afficher/masquer boutons et menus). */
    public function droits(): array
    {
        return [
            'voir_detail_etat_civil' => $this->peutVoirDetailEtatCivil(),
            'changer_statut' => true,                       // sur les dossiers qu'on voit
            'affecter' => $this->peutAffecter(),
            'gerer_referentiels' => $this->peutGererReferentiels(),
            'voir_a_verifier' => $this->peutVoirAVerifier(),
            'gerer_doublons' => true,                       // sur les dossiers qu'on voit
        ];
    }

    public function aRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }
}
