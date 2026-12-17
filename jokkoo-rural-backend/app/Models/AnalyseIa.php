<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AnalyseIa extends Model
{
    protected $table = 'analyses_ia';
    public const UPDATED_AT = null;
    protected $guarded = [];
    protected $casts = [
        'sortie_json' => 'array',
        'correction_humaine' => 'array',
        'confiance' => 'float',
        'duree_ms' => 'integer',
    ];
}
