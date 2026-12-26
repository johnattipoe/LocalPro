<?php

namespace App\Http\Controllers\Admin\AdminSettingsController;

use App\Http\Controllers\Controller\Controller;
use App\Models\AdminSettingChange;
use App\Models\SmsDelivery;
use App\Services\PlatformSettings\PlatformSettings;
use Illuminate\Http\Request;

class AdminSettingsController extends Controller
{
    public function index(PlatformSettings $settings)
    {
        return view('admin.settings.index', [
            'settings' => $settings->all(),
            'integrations' => [
                'Paystack payments' => filled(config('services.paystack.secret_key')) && filled(config('services.paystack.public_key')),
                'Google sign-in' => filled(config('services.google.client_id')) && filled(config('services.google.client_secret')),
                'Facebook sign-in' => filled(config('services.facebook.client_id')) && filled(config('services.facebook.client_secret')),
                'Sailup SMS' => filled(config('services.sms.api_key')) && filled(config('services.sms.sender')),
                'Push notifications' => filled(config('services.push.vapid_public')) && filled(config('services.push.vapid_private')),
                'Mail delivery' => config('mail.default') !== 'log'
                    && (filled(config('mail.mailers.'.config('mail.default').'.host'))
                        || config('mail.default') === 'sendliberty'),
            ],
            'changes' => AdminSettingChange::query()->with('admin:id,name')->latest()->limit(30)->get(),
            'smsDeliveries' => SmsDelivery::query()->with('user:id,name')->latest()->limit(30)->get(),
        ]);
    }

    public function update(Request $request, PlatformSettings $settings)
    {
        $cities = $request->input('cities');
        if (is_array($cities)) {
            $request->merge([
                'cities' => array_map(
                    static fn ($city) => is_string($city) ? trim($city) : $city,
                    $cities
                ),
            ]);
        }

        $data = $request->validate([
            'app_name' => ['required', 'string', 'max:80'],
            'support_email' => ['nullable', 'email', 'max:180'],
            'support_phone' => ['nullable', 'string', 'max:32'],
            'service_region' => ['required', 'string', 'max:120'],
            'cities' => ['required', 'array', 'min:1', 'max:20'],
            'cities.*' => ['required', 'string', 'max:80', 'distinct:ignore_case'],
            'registration_open' => ['required', 'boolean'],
            'commission_percentage' => ['required', 'numeric', 'min:0', 'max:50'],
            'minimum_payout' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'maximum_payout' => ['nullable', 'numeric', 'gt:minimum_payout', 'max:100000000'],
            'otp_expiry_minutes' => ['required', 'integer', 'min:5', 'max:30'],
            'otp_max_attempts' => ['required', 'integer', 'min:3', 'max:10'],
            'otp_resend_cooldown_seconds' => ['required', 'integer', 'min:30', 'max:300'],
            'otp_max_sends_per_hour' => ['required', 'integer', 'min:2', 'max:10'],
        ]);

        $data['cities'] = array_values(array_map('trim', $data['cities']));
        $data['maximum_payout'] = $data['maximum_payout'] ?? null;
        $data['commission_percentage'] = (float) $data['commission_percentage'];
        $data['minimum_payout'] = (float) $data['minimum_payout'];
        $data['maximum_payout'] = $data['maximum_payout'] === null ? null : (float) $data['maximum_payout'];
        $data['registration_open'] = $request->boolean('registration_open');
        $data['app_name'] = trim($data['app_name']);
        $data['service_region'] = trim($data['service_region']);

        $settings->save($data, $request->user());

        return redirect()->route('admin.settings.index')->with('status', 'Platform settings saved. Changes are recorded in the audit history.');
    }
}
