<?php

namespace App\Models;

class TypeSignalement extends ModeleTable
{
    protected $table = 'types_signalement';
    protected $primaryKey = 'code';          // NAI, DEC, PAN
    protected $casts = ['touche_ussd' => 'integer'];
}
