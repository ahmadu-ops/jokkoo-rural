<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Responsable extends ModeleTable
{
    protected $table = 'responsables';
    protected $primaryKey = 'id_responsable'; // RESP-01 … RESP-07

    public function signalements(): HasMany
    {
        return $this->hasMany(Signalement::class, 'id_responsable', 'id_responsable');
    }
}
