<?php

namespace App\Services\PlatformSettings;

use App\Models\AdminSettingChange;
use App\Models\PlatformSetting as PlatformSettingRecord;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\In;
use Illuminate\Validation\Rule;

class PlatformSettings
{
    private const CACHE_KEY = 'platform.settings.values';

    public function defaults(): array
    {
        return [
            'app_name' => config('app.name', 'LocalPro'),
            'support_email' => config('mail.from.address', ''),
            'support_phone' => '',
            'service_region' => 'Volta Region, Ghana',
            'cities' => ['Ho', 'Hohoe', 'Keta', 'Aflao'],
            'registration_open' => true,
            'provider_approval_required' => true,
            'currency' => 'GHS',
            'commission_percentage' => 0,
            'minimum_payout' => 0,
            'maximum_payout' => null,
            'otp_expiry_minutes' => 10,
            'otp_max_attempts' => 5,
            'otp_resend_cooldown_seconds' => 60,
            'otp_max_sends_per_hour' => 5,
        ];
    }

    public function all(): array
    {
        return Cache::remember(self::CACHE_KEY, now()->addMinutes(10), function (): array {
            $values = $this->defaults();
            foreach (PlatformSettingRecord::query()->get(['key', 'value']) as $setting) {
                $values[$setting->key] = json_decode($setting->value, true);
            }

            return $values;
        });
    }

    public function get(string $key): mixed
    {
        return $this->all()[$key] ?? $this->defaults()[$key] ?? null;
    }

    public function cities(): array
    {
        $cities = $this->get('cities');

        return is_array($cities) && $cities !== [] ? array_values($cities) : $this->defaults()['cities'];
    }

    public function cityRule(): In
    {
        return Rule::in($this->cities());
    }

    public function save(array $settings, User $admin): void
    {
        DB::transaction(function () use ($settings, $admin): void {
            foreach ($settings as $key => $value) {
                $encoded = json_encode($value, JSON_THROW_ON_ERROR);
                $setting = PlatformSettingRecord::query()->whereKey($key)->lockForUpdate()->first();
                $oldValue = $setting?->value;
                if ($oldValue !== null && json_decode($oldValue, true) === $value) {
                    continue;
                }

                PlatformSettingRecord::query()->updateOrCreate(
                    ['key' => $key],
                    ['value' => $encoded]
                );

                AdminSettingChange::query()->create([
                    'user_id' => $admin->id,
                    'setting_key' => $key,
                    'old_value' => $oldValue,
                    'new_value' => $encoded,
                ]);
            }
        });

        Cache::forget(self::CACHE_KEY);
    }
}
