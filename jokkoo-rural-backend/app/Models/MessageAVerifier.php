<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MessageAVerifier extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'messages_a_verifier';
    protected $primaryKey = 'id_message';
    public $incrementing = false;
    protected $keyType = 'int';
    protected $guarded = [];
    protected $casts = ['traite_at' => 'datetime'];

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'id_message', 'id');
    }

    public function analyses(): HasMany
    {
        return $this->hasMany(AnalyseIa::class, 'id_message', 'id_message');
    }
}
