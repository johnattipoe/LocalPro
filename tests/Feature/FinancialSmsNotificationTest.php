<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\ProviderPayout;
use App\Models\ProviderProfile;
use App\Models\ServiceRequest;
use App\Models\SmsDelivery;
use App\Models\User;
use App\Services\PaymentService\PaymentService;
use App\Services\PayoutService\PayoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class FinancialSmsNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_successful_payment_sends_sms_to_customer_and_provider(): void
    {
        Notification::fake();
        $customer = $this->smsUser('customer', '+233200000201');
        $providerUser = $this->smsUser('provider', '+233200000202');
        $provider = $this->providerProfile($providerUser);
        $serviceRequest = $this->serviceRequest($customer, $provider);
        $booking = Booking::create([
            'customer_id' => $customer->id,
            'provider_profile_id' => $provider->id,
            'service_request_id' => $serviceRequest->id,
            'final_price' => '125.00',
            'status' => 'completed',
        ]);
        $payment = Payment::create([
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'amount' => '125.00',
            'currency' => 'GHS',
            'provider_reference' => 'LP-SMS-PAYMENT',
            'status' => 'pending',
        ]);
        $this->fakeServices(['status' => true, 'data' => [
            'status' => 'success',
            'reference' => 'LP-SMS-PAYMENT',
            'amount' => 12500,
            'currency' => 'GHS',
        ]]);

        $this->assertTrue(app(PaymentService::class)->confirm($payment));

        $this->assertSmsSentTo($customer->phone, 'Payment received: Your payment of GHS 125.00 for your Plumber booking was confirmed.');
        $this->assertSmsSentTo($providerUser->phone, 'Payment received: A payment of GHS 125.00 for your Plumber booking was confirmed.');
        $this->assertSame(2, SmsDelivery::whereIn('user_id', [$customer->id, $providerUser->id])->count());
    }

    public function test_failed_checkout_notifies_the_customer_by_sms(): void
    {
        Notification::fake();
        $customer = $this->smsUser('customer', '+233200000203');
        $providerUser = $this->smsUser('provider', '+233200000204');
        $provider = $this->providerProfile($providerUser);
        $serviceRequest = $this->serviceRequest($customer, $provider);
        $booking = Booking::create([
            'customer_id' => $customer->id,
            'provider_profile_id' => $provider->id,
            'service_request_id' => $serviceRequest->id,
            'final_price' => '125.00',
            'status' => 'completed',
        ]);
        $payment = Payment::create([
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'amount' => '125.00',
            'currency' => 'GHS',
            'provider_reference' => 'LP-SMS-FAILED-CHECKOUT',
            'status' => 'pending',
        ]);
        $this->fakeServices(null);

        $url = app(PaymentService::class)->startCheckout($payment, $customer->email, 'https://localpro.test/callback', []);

        $this->assertNull($url);
        $this->assertSame('failed', $payment->fresh()->status);
        $this->assertSmsSentTo($customer->phone, 'Checkout could not start: We could not start checkout for your Plumber booking. Please try again.');
    }

    public function test_payout_review_and_payment_statuses_send_sms_without_admin_notes_or_references(): void
    {
        Notification::fake();
        $providerUser = $this->smsUser('provider', '+233200000205');
        $profile = $this->providerProfile($providerUser);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $payout = ProviderPayout::create([
            'provider_profile_id' => $profile->id,
            'requested_by' => $providerUser->id,
            'amount' => '80.00',
            'currency' => 'GHS',
            'status' => 'requested',
        ]);
        $this->fakeServices(null);

        $payouts = app(PayoutService::class);
        $payouts->review($payout, $admin, 'approved', null, 'Internal admin note.');
        $payouts->review($payout->fresh(), $admin, 'paid', 'BANK-TRANSFER-123', null);

        $this->assertSmsSentTo($providerUser->phone, 'Payout update: Your GHS 80.00 payout request was approved.');
        $this->assertSmsSentTo($providerUser->phone, 'Payout update: Your GHS 80.00 payout request was marked as paid.');
        Http::assertSentCount(2);
    }

    public function test_admin_settings_show_recent_sms_submission_status_without_private_message_data(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $recipient = User::factory()->create(['role' => 'customer', 'name' => 'SMS Recipient']);
        SmsDelivery::create([
            'user_id' => $recipient->id,
            'provider' => 'sailup',
            'provider_message_id' => 'delivery-status-test',
            'status' => 'pending',
            'submitted_at' => now(),
            'delivery_updated_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.settings.index'))
            ->assertOk()
            ->assertSee('Recent SMS submissions')
            ->assertSee('SMS Recipient')
            ->assertSee('delivery-status-test')
            ->assertSee('Pending');
    }

    private function fakeServices(?array $verification): void
    {
        Config::set('services.sms.api_key', 'test-api-key');
        Config::set('services.sms.sender', 'LocalPro');
        Config::set('services.paystack.secret_key', 'test-paystack-key');
        Config::set('services.paystack.base_url', 'https://api.paystack.co');
        $message = 0;
        Http::fake(function (Request $request) use (&$message, $verification) {
            if ($request->url() === 'https://api.sailup.io/v1/sms/') {
                $message++;

                return Http::response([
                    'messages' => [['id' => 'financial-sms-'.$message, 'status' => 'queued', 'delivery_status' => 'pending']],
                ], 202);
            }

            if ($request->url() === 'https://api.paystack.co/transaction/verify/LP-SMS-PAYMENT') {
                return Http::response($verification ?? [], $verification ? 200 : 503);
            }

            return Http::response(['status' => false], 503);
        });
    }

    private function smsUser(string $role, string $phone): User
    {
        $user = User::factory()->create([
            'role' => $role,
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

    private function providerProfile(User $user): ProviderProfile
    {
        return ProviderProfile::create([
            'user_id' => $user->id,
            'profession' => 'Plumber',
            'city' => 'Ho',
            'verification_status' => 'approved',
        ]);
    }

    private function serviceRequest(User $customer, ProviderProfile $provider): ServiceRequest
    {
        return ServiceRequest::create([
            'customer_id' => $customer->id,
            'provider_profile_id' => $provider->id,
            'description' => 'Repair a leaking kitchen sink.',
            'city' => 'Ho',
            'status' => 'completed',
        ]);
    }

    private function assertSmsSentTo(string $phone, string $body): void
    {
        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.sailup.io/v1/sms/'
            && $request['to'] === [$phone]
            && $request['body'] === $body);
    }
}
