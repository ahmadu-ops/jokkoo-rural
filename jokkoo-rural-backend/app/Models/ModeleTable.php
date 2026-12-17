<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Base pour les tables FOURNIES par le SQL (clés primaires TEXTE, pas de created_at/updated_at).
 */
abstract class ModeleTable extends Model
{
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = false;
    protected $guarded = [];
}
