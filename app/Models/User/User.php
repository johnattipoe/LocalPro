<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'role',
        'city',
        'is_active',
        'password',
        'phone_verification_required',
        'sms_notifications_enabled',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'is_active' => 'boolean',
        'phone_verified' => 'boolean',
        'sms_notifications_enabled' => 'boolean',
        'sms_consent_at' => 'datetime',
        'phone_verification_required' => 'boolean',
    ];

    public function providerProfile()
    {
        return $this->hasOne(ProviderProfile::class);
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(FavoriteProvider::class);
    }

    public function favoriteProviders(): BelongsToMany
    {
        return $this->belongsToMany(ProviderProfile::class, 'favorite_providers', 'user_id', 'provider_profile_id')
            ->withTimestamps();
    }
}
