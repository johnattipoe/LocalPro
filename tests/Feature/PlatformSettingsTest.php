<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\ProviderPayout;
use App\Models\ProviderProfile;
use App\Services\PayoutService\PayoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PlatformSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_save_settings_and_city_values_are_used_by_web_and_mobile(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $this->actingAs($admin)->put(route('admin.settings.update'), [
            'app_name' => 'LocalPro Test',
            'support_email' => 'help@example.test',
            'support_phone' => '+233200000000',
            'service_region' => 'Greater Accra, Ghana',
            'cities' => ['Accra', 'Tema'],
            'registration_open' => '1',
            'commission_percentage' => '0',
            'minimum_payout' => '0',
            'maximum_payout' => '',
            'otp_expiry_minutes' => '10',
            'otp_max_attempts' => '5',
            'otp_resend_cooldown_seconds' => '60',
            'otp_max_sends_per_hour' => '5',
        ])->assertRedirect(route('admin.settings.index'));

        $this->post(route('logout'));
        $this->assertDatabaseHas('platform_settings', [
            'key' => 'cities',
            'value' => '["Accra","Tema"]',
        ]);
        $this->assertDatabaseHas('admin_setting_changes', [
            'user_id' => $admin->id,
            'setting_key' => 'cities',
        ]);

        $this->get(route('register'))
            ->assertOk()
            ->assertSee('Accra')
            ->assertDontSee('Hohoe');

        $this->getJson('/api/mobile/auth/config')
            ->assertOk()
            ->assertJsonPath('app_name', 'LocalPro Test')
            ->assertJsonPath('cities', ['Accra', 'Tema']);
    }

    public function test_invalid_settings_are_rejected_and_non_admins_cannot_update_them(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $payload = [
            'app_name' => 'LocalPro',
            'service_region' => 'Volta Region, Ghana',
            'cities' => ['Ho', '   '],
            'registration_open' => '1',
            'commission_percentage' => '51',
            'minimum_payout' => '0',
            'maximum_payout' => '',
            'otp_expiry_minutes' => '10',
            'otp_max_attempts' => '5',
            'otp_resend_cooldown_seconds' => '60',
            'otp_max_sends_per_hour' => '5',
        ];

        $this->actingAs($admin)
            ->from(route('admin.settings.index'))
            ->put(route('admin.settings.update'), $payload)
            ->assertSessionHasErrors(['cities.1', 'commission_percentage']);

        $customer = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $this->actingAs($customer)
            ->put(route('admin.settings.update'), $payload)
            ->assertForbidden();
    }

    public function test_closing_registration_blocks_web_and_mobile_signup(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin)->put(route('admin.settings.update'), [
            'app_name' => 'LocalPro',
            'service_region' => 'Volta Region, Ghana',
            'cities' => ['Ho'],
            'registration_open' => '0',
            'commission_percentage' => '0',
            'minimum_payout' => '0',
            'maximum_payout' => '',
            'otp_expiry_minutes' => '10',
            'otp_max_attempts' => '5',
            'otp_resend_cooldown_seconds' => '60',
            'otp_max_sends_per_hour' => '5',
        ])->assertRedirect(route('admin.settings.index'));

        $this->post(route('logout'));
        $this->get(route('register'))->assertOk()->assertSee('registration is temporarily paused');
        $this->post(route('register.store'), [])->assertSessionHasErrors('registration');
        $this->postJson('/api/mobile/auth/register', [])->assertForbidden();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_commission_and_payout_limits_are_applied_to_available_balance_and_requests(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $providerUser = User::factory()->create(['role' => 'provider', 'is_active' => true]);
        $customer = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $provider = ProviderProfile::create([
            'user_id' => $providerUser->id,
            'profession' => 'Plumber',
            'city' => 'Ho',
            'region' => 'Volta Region',
            'verification_status' => 'approved',
        ]);
        $booking = Booking::create([
            'customer_id' => $customer->id,
            'provider_profile_id' => $provider->id,
            'status' => 'completed',
        ]);
        Payment::create([
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'amount' => 100,
            'status' => 'paid',
        ]);
        ProviderPayout::create([
            'provider_profile_id' => $provider->id,
            'requested_by' => $providerUser->id,
            'amount' => 20,
            'currency' => 'GHS',
            'status' => 'requested',
        ]);

        $settings = app(\App\Services\PlatformSettings\PlatformSettings::class);
        $settings->save([
            'commission_percentage' => 10.0,
            'minimum_payout' => 10.0,
            'maximum_payout' => 60.0,
        ], $admin);
        $service = app(PayoutService::class);

        $this->assertSame(70.0, $service->availableAmount($provider));

        try {
            $service->request($provider, $providerUser, 5);
            $this->fail('A payout below the configured minimum should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
        }

        try {
            $service->request($provider, $providerUser, 61);
            $this->fail('A payout above the configured maximum should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
        }
    }
}
