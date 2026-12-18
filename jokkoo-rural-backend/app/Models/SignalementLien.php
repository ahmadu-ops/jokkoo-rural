<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SignalementLien extends Model
{
    protected $table = 'signalement_liens';
    public const UPDATED_AT = null;
    protected $guarded = [];

    public function confirmePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirme_par');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Signalement::class, 'code_parent', 'code');
    }

    public function enfant(): BelongsTo
    {
        return $this->belongsTo(Signalement::class, 'code_enfant', 'code');
    }
}
