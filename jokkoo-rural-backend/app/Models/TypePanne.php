<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TypePanne extends ModeleTable
{
    protected $table = 'types_panne';
    protected $primaryKey = 'code';          // FORAGE, LAMPADAIRE… ; type_equipement = forage, lampadaire…
    protected $casts = ['touche_ussd' => 'integer'];

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Responsable::class, 'id_responsable', 'id_responsable');
    }
}
