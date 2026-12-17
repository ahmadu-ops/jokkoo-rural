<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Village extends ModeleTable
{
    protected $table = 'villages';
    protected $primaryKey = 'code';          // NDG-01 … NDG-58
    protected $hidden = ['geom'];            // géométrie PostGIS : passer par ST_AsGeoJSON
    protected $casts = ['numero_ussd' => 'integer', 'latitude' => 'float', 'longitude' => 'float'];

    public function relais(): HasMany
    {
        return $this->hasMany(Relais::class, 'code_village', 'code');
    }

    public function signalements(): HasMany
    {
        return $this->hasMany(Signalement::class, 'code_village', 'code');
    }
}
