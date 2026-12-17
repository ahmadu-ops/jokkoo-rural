<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SessionMenu extends Model
{
    protected $table = 'sessions_menu';
    public $incrementing = false;
    protected $keyType = 'string';           // sessionId / callId
    protected $guarded = [];
    protected $casts = ['donnees' => 'array', 'expire_at' => 'datetime'];
}
