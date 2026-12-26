<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\ProviderProfile;
use App\Models\ServiceCategory;
use App\Models\ServiceRequest;
use App\Models\SmsDelivery;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class BookingSmsNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_booking_request_acceptance_and_cancellation_send_sms_to_the_participants(): void
    {
        Notification::fake();
        $this->fakeSmsGateway();
        $this->seed(\Database\Seeders\ServiceCategorySeeder::class);
        $category = ServiceCategory::where('slug', 'plumber')->firstOrFail();
        $customer = $this->smsUser('customer', '+233200000101');
        $provider = $this->smsUser('provider', '+233200000102');
        $profile = ProviderProfile::create([
            'user_id' => $provider->id,
            'profession' => 'Plumber',
            'city' => 'Ho',
            'verification_status' => 'approved',
        ]);

        $this->actingAs($customer)->post('/customer/requests', [
            'provider_profile_id' => $profile->id,
            'service_category_id' => $category->id,
            'description' => 'Repair a leaking kitchen sink.',
            'city' => 'Ho',
        ])->assertRedirect();

        $serviceRequest = ServiceRequest::firstOrFail();
        $this->actingAs($provider)->patch('/provider/bookings/'.$serviceRequest->id, [
            'status' => 'accepted',
            'quoted_price' => 150,
        ])->assertRedirect();
        $this->actingAs($provider)->patch('/provider/bookings/'.$serviceRequest->id, [
            'status' => 'accepted',
            'quoted_price' => 175,
            'scheduled_at' => now()->addDays(3)->format('Y-m-d H:i:s'),
        ])->assertRedirect();
        $this->actingAs($customer)->patch('/customer/requests/'.$serviceRequest->id.'/cancel')->assertRedirect();

        Http::assertSentCount(6);
        $this->assertSame(6, SmsDelivery::whereIn('user_id', [$customer->id, $provider->id])->count());
        $this->assertDatabaseHas('sms_deliveries', [
            'user_id' => $customer->id,
            'provider' => 'sailup',
            'status' => 'pending',
            'error_code' => null,
        ]);
        $this->assertSmsSentTo($provider->phone, 'New service request: Customer sent you a request for Plumber.');
        $this->assertSmsSentTo($customer->phone, 'Request sent: Your service request was sent to Provider.');
        $this->assertSmsSentTo($customer->phone, 'Request accepted: Provider marked your request as accepted.');
        $this->assertSmsSentTo($customer->phone, 'Booking details updated: Provider updated the quote or schedule for your accepted request.');
        $this->assertSmsSentTo($provider->phone, 'Service request cancelled: Customer cancelled their service request.');
        $this->assertSmsSentTo($customer->phone, 'Booking cancelled: Your Plumber request was cancelled.');
    }

    public function test_booking_reminders_sms_both_verified_enabled_participants_once(): void
    {
        Notification::fake();
        $this->fakeSmsGateway();
        $now = now()->startOfHour();
        $this->travelTo($now);
        $this->seed(\Database\Seeders\ServiceCategorySeeder::class);
        $category = ServiceCategory::where('slug', 'plumber')->firstOrFail();
        $customer = $this->smsUser('customer', '+233200000103');
        $provider = $this->smsUser('provider', '+233200000104');
        $profile = ProviderProfile::create([
            'user_id' => $provider->id,
            'profession' => 'Plumber',
            'city' => 'Ho',
            'verification_status' => 'approved',
        ]);
        $serviceRequest = ServiceRequest::create([
            'customer_id' => $customer->id,
            'provider_profile_id' => $profile->id,
            'service_category_id' => $category->id,
            'description' => 'Repair a leaking kitchen sink.',
            'city' => 'Ho',
            'status' => 'accepted',
        ]);
        $booking = Booking::create([
            'customer_id' => $customer->id,
            'provider_profile_id' => $profile->id,
            'service_request_id' => $serviceRequest->id,
            'scheduled_at' => $now->copy()->addHours(24)->addMinutes(30),
            'status' => 'accepted',
        ]);

        Artisan::call('bookings:send-reminders', ['--hours' => 24]);
        Artisan::call('bookings:send-reminders', ['--hours' => 24]);

        Http::assertSentCount(2);
        $this->assertSmsSentTo($customer->phone, 'Upcoming booking reminder: You have a booking for Plumber on '.$booking->scheduled_at->format('M j, Y · g:i A').'.');
        $this->assertSmsSentTo($provider->phone, 'Booking reminder: Your Plumber appointment is on '.$booking->scheduled_at->format('M j, Y g:i A').'.');
        $this->assertNotNull($booking->fresh()->reminder_sent_at);
    }

    public function test_sms_is_not_sent_without_an_enabled_preference_and_verified_phone(): void
    {
        $this->fakeSmsGateway();
        $disabled = User::factory()->create([
            'role' => 'customer',
            'phone' => '+233200000105',
            'phone_verified' => true,
            'sms_notifications_enabled' => false,
        ]);
        $unverified = User::factory()->create([
            'role' => 'customer',
            'phone' => '+233200000106',
            'phone_verified' => true,
            'sms_notifications_enabled' => true,
        ]);

        app(\App\Services\NotificationService\NotificationService::class)
            ->send($disabled, 'Booking update', 'This should not be sent.', ['sms']);
        app(\App\Services\NotificationService\NotificationService::class)
            ->send($unverified, 'Booking update', 'This should not be sent.', ['sms']);

        Http::assertNothingSent();
    }

    public function test_failed_sms_submission_is_recorded_with_a_generic_error_code(): void
    {
        Config::set('services.sms.api_key', 'test-api-key');
        Config::set('services.sms.sender', 'LocalPro');
        Http::fake([
            'api.sailup.io/v1/sms/' => Http::response(['detail' => 'Sensitive provider response'], 400),
        ]);
        $customer = $this->smsUser('customer', '+233200000110');

        app(\App\Services\NotificationService\NotificationService::class)
            ->send($customer, 'Booking update', 'Private booking information.', ['sms']);

        $this->assertDatabaseHas('sms_deliveries', [
            'user_id' => $customer->id,
            'provider_message_id' => null,
            'status' => 'failed',
            'error_code' => 'provider_rejected',
        ]);
        $this->assertDatabaseMissing('sms_deliveries', ['provider_message_id' => 'Sensitive provider response']);
    }

    public function test_provider_can_update_sms_notification_preference(): void
    {
        $provider = $this->smsUser('provider', '+233200000107');
        $this->actingAs($provider);

        $this->patch('/provider/settings/sms', ['sms_notifications_enabled' => '0'])
            ->assertRedirect();

        $fresh = $provider->fresh();
        $this->assertFalse($fresh->sms_notifications_enabled);
        $this->assertNull($fresh->sms_consent_at);
        $this->assertNull($fresh->sms_consent_source);
    }

    public function test_customer_can_update_sms_notification_preference(): void
    {
        $customer = $this->smsUser('customer', '+233200000108');
        $this->actingAs($customer);

        $this->patch('/customer/settings/sms', ['sms_notifications_enabled' => '0'])
            ->assertRedirect();

        $this->assertFalse($customer->fresh()->sms_notifications_enabled);
    }

    public function test_sms_is_off_until_a_user_explicitly_opts_in(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
            'phone' => '+233200000109',
            'phone_verified' => true,
        ]);
        $this->assertFalse($customer->fresh()->sms_notifications_enabled);
        $this->assertNull($customer->fresh()->sms_consent_at);

        $this->actingAs($customer)
            ->patch('/customer/settings/sms', ['sms_notifications_enabled' => '1'])
            ->assertRedirect();

        $fresh = $customer->fresh();
        $this->assertTrue($fresh->sms_notifications_enabled);
        $this->assertNotNull($fresh->sms_consent_at);
        $this->assertSame('customer_settings', $fresh->sms_consent_source);
    }

    private function fakeSmsGateway(): void
    {
        Config::set('services.sms.api_key', 'test-api-key');
        Config::set('services.sms.sender', 'LocalPro');
        $message = 0;
        Http::fake(function (Request $request) use (&$message) {
            if ($request->url() === 'https://api.sailup.io/v1/sms/') {
                $message++;

                return Http::response([
                    'messages' => [['id' => 'message-'.$message, 'status' => 'queued', 'delivery_status' => 'pending']],
                ], 202);
            }

            return Http::response([], 200);
        });
    }

    private function smsUser(string $role, string $phone): User
    {
        $user = User::factory()->create([
            'role' => $role,
            'name' => $role === 'customer' ? 'Customer' : 'Provider',
            'is_active' => true,
            'phone' => $phone,
            'phone_verified' => true,
            'sms_notifications_enabled' => true,
        ]);

        $user->forceFill([
            'sms_consent_at' => now(),
            'sms_consent_source' => $role.'_settings',
        ])->save();

        return $user;
    }

    private function assertSmsSentTo(string $phone, string $body): void
    {
        Http::assertSent(fn ($request) => $request->url() === 'https://api.sailup.io/v1/sms/'
            && $request['to'] === [$phone]
            && $request['body'] === $body);
    }
}
