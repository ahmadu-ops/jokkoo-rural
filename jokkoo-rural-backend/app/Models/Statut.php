<?php

namespace App\Models;

class Statut extends ModeleTable
{
    protected $table = 'statuts';
    protected $primaryKey = 'code';          // RECU, RAPPELE, REMONTE, REGLE
}
