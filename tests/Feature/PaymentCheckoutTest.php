<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\ProviderProfile;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Notifications\PaymentReceiptEmailNotification\PaymentReceiptEmailNotification;
use App\Services\PaymentService\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PaymentCheckoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_repeated_checkout_reuses_the_pending_payment(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $providerUser = User::factory()->create(['role' => 'provider']);
        $provider = ProviderProfile::create([
            'user_id' => $providerUser->id,
            'profession' => 'Plumber',
            'city' => 'Ho',
            'verification_status' => 'approved',
        ]);
        $serviceRequest = ServiceRequest::create([
            'customer_id' => $customer->id,
            'provider_profile_id' => $provider->id,
            'description' => 'Repair a leaking kitchen sink.',
            'city' => 'Ho',
            'status' => 'completed',
        ]);
        Booking::create([
            'customer_id' => $customer->id,
            'provider_profile_id' => $provider->id,
            'service_request_id' => $serviceRequest->id,
            'final_price' => '125.00',
            'status' => 'completed',
        ]);

        Config::set('services.paystack.secret_key', 'test-secret');
        Config::set('services.paystack.base_url', 'https://api.paystack.co');
        $references = [];
        Http::fake(function (ClientRequest $request) use (&$references) {
            $references[] = $request->data()['reference'];

            return Http::response([
                'status' => true,
                'data' => ['authorization_url' => 'https://checkout.paystack.com/test'],
            ]);
        });

        $checkoutUrl = route('customer.payments.initialize', $serviceRequest);
        $this->actingAs($customer)->post($checkoutUrl)->assertRedirect('https://checkout.paystack.com/test');
        $this->post($checkoutUrl)->assertRedirect('https://checkout.paystack.com/test');

        $this->assertSame(1, Payment::where('booking_id', $serviceRequest->booking->id)->count());
        $this->assertCount(2, $references);
        $this->assertSame($references[0], $references[1]);
    }

    public function test_successful_payment_sends_one_receipt_email(): void
    {
        Notification::fake();
        $customer = User::factory()->create(['role' => 'customer']);
        $providerUser = User::factory()->create(['role' => 'provider']);
        $provider = ProviderProfile::create([
            'user_id' => $providerUser->id,
            'profession' => 'Plumber',
            'city' => 'Ho',
            'verification_status' => 'approved',
        ]);
        $serviceRequest = ServiceRequest::create([
            'customer_id' => $customer->id,
            'provider_profile_id' => $provider->id,
            'description' => 'Repair a leaking kitchen sink.',
            'city' => 'Ho',
            'status' => 'completed',
        ]);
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
            'provider_reference' => 'LP-RECEIPT-TEST',
            'status' => 'pending',
        ]);
        Config::set('services.paystack.secret_key', 'test-secret');
        Config::set('services.paystack.base_url', 'https://api.paystack.co');
        Http::fake([
            'https://api.paystack.co/transaction/verify/LP-RECEIPT-TEST' => Http::response([
                'status' => true,
                'data' => [
                    'status' => 'success',
                    'reference' => 'LP-RECEIPT-TEST',
                    'amount' => 12500,
                    'currency' => 'GHS',
                ],
            ]),
        ]);

        $payments = app(PaymentService::class);
        $this->assertTrue($payments->confirm($payment));
        $this->assertTrue($payments->confirm($payment));

        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'paid']);
        Notification::assertSentTo($customer, PaymentReceiptEmailNotification::class, function ($notification) use ($customer) {
            $mail = $notification->toMail($customer);

            return $mail->subject === 'Payment receipt for your LocalPro service'
                && in_array('Amount paid: GHS 125.00', $mail->introLines, true);
        });
        Notification::assertSentToTimes($customer, PaymentReceiptEmailNotification::class, 1);
    }
}
