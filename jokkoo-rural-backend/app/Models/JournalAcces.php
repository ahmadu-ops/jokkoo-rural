<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JournalAcces extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'journal_acces';
    protected $guarded = [];

    /** Note un accès à un dossier d'état civil (naissance/décès). Sans effet pour une panne. */
    public static function noter(?User $user, Signalement $s, string $action): void
    {
        if (! $s->estEtatCivil()) {
            return;
        }
        self::create([
            'user_id' => $user?->id,
            'code_signalement' => $s->code,
            'action' => $action,
            'ip' => request()?->ip(),
        ]);
    }
}
