<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Message extends Model
{
    protected $table = 'messages';           // id "serial" : entier auto-incrémenté
    public $timestamps = false;              // la colonne s'appelle `date`
    protected $guarded = [];
    protected $casts = ['date' => 'datetime'];

    public function signalement(): BelongsTo
    {
        return $this->belongsTo(Signalement::class, 'code_signalement', 'code');
    }
}
