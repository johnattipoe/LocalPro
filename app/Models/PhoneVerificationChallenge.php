<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PhoneVerificationChallenge extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'user_id',
        'purpose',
        'phone',
        'code_hash',
        'token_hash',
        'attempts',
        'sends',
        'expires_at',
        'last_sent_at',
    ];

    protected $hidden = [
        'code_hash',
        'token_hash',
    ];

    protected $casts = [
        'attempts' => 'integer',
        'sends' => 'integer',
        'expires_at' => 'datetime',
        'last_sent_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
