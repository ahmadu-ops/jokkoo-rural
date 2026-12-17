<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LimiteCommune extends Model
{
    protected $table = 'limite_commune';     // clé "serial" : entière, auto-incrémentée
    public $timestamps = false;
    protected $guarded = [];
    protected $hidden = ['geom'];
}
