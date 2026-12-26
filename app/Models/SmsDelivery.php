<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class SmsDelivery extends Model
{
    protected $fillable = [
        'user_id',
        'provider',
        'provider_message_id',
        'status',
        'error_code',
        'submitted_at',
        'delivery_updated_at',
    ];

    protected $casts = [
        'submitted_at' => 'datetime',
        'delivery_updated_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
