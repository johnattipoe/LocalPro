<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdminSettingChange extends Model
{
    protected $fillable = [
        'user_id',
        'setting_key',
        'old_value',
        'new_value',
    ];

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function decodedOldValue(): mixed
    {
        return $this->old_value === null ? null : json_decode($this->old_value, true);
    }

    public function decodedNewValue(): mixed
    {
        return json_decode($this->new_value, true);
    }
}
