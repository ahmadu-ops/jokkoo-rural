<?php

namespace App\Models;

class Canal extends ModeleTable
{
    protected $table = 'canaux';
    protected $primaryKey = 'code';          // SMS, USSD, APPEL
}
