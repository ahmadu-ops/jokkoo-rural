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

    public function aRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }
}
