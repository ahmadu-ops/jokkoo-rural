<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Relais extends ModeleTable
{
    protected $table = 'relais';
    protected $primaryKey = 'id_relais';     // R-001 …

    public function village(): BelongsTo
    {
        return $this->belongsTo(Village::class, 'code_village', 'code');
    }

    public function signalements(): HasMany
    {
        return $this->hasMany(Signalement::class, 'id_relais', 'id_relais');
    }
}
