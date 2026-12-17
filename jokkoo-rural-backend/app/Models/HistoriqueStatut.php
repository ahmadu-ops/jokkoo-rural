<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HistoriqueStatut extends Model
{
    protected $table = 'historique_statuts';
    public const UPDATED_AT = null;          // seule created_at existe
    protected $guarded = [];
}
