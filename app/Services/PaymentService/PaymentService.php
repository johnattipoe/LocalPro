<?php

namespace App\Services\PaymentService;

use App\Models\Payment;
use App\Notifications\PaymentReceiptEmailNotification\PaymentReceiptEmailNotification;
use App\Services\NotificationService\NotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Throwable;

class PaymentService
{
    public function __construct(private NotificationService $notifications)
    {
    }

    public function startCheckout(Payment $payment, string $email, string $callbackUrl, array $metadata): ?string
    {
        $secret = config('services.paystack.secret_key');
        if (! $secret) {
            return null;
        }

        $amount = (int) round(((float) $payment->amount) * 100);
        try {
            $response = Http::withToken($secret)->acceptJson()->timeout(20)
                ->post(rtrim(config('services.paystack.base_url'), '/') . '/transaction/initialize', [
                    'email' => $email,
                    'amount' => $amount,
                    'currency' => $payment->currency,
                    'reference' => $payment->provider_reference,
                    'callback_url' => $callbackUrl,
                    'metadata' => $metadata,
                ]);
        } catch (\Throwable $exception) {
            report($exception);
            $payment->update(['status' => 'failed']);
            $this->notifyCheckoutFailure($payment);

            return null;
        }

        $url = $response->json('data.authorization_url');
        $host = is_string($url) ? parse_url($url, PHP_URL_HOST) : null;
        if (! $response->successful() || ! $response->json('status') || $host !== 'checkout.paystack.com') {
            $payment->update(['status' => 'failed']);
            $this->notifyCheckoutFailure($payment);

            return null;
        }

        return $url;
    }

    public function confirm(Payment $payment): bool
    {
        if ($payment->status === 'paid') {
            return true;
        }

        $secret = config('services.paystack.secret_key');
        if (! $secret || ! $payment->provider_reference) {
            return false;
        }

        try {
            $response = Http::withToken($secret)->acceptJson()->timeout(20)
                ->get(rtrim(config('services.paystack.base_url'), '/') . '/transaction/verify/' . urlencode($payment->provider_reference));
        } catch (\Throwable $exception) {
            report($exception);
            return false;
        }

        $data = $response->json('data');
        $expectedAmount = (int) round(((float) $payment->amount) * 100);
        if (! $response->successful() || ! $response->json('status')
            || data_get($data, 'status') !== 'success'
            || data_get($data, 'reference') !== $payment->provider_reference
            || (int) data_get($data, 'amount') !== $expectedAmount
            || data_get($data, 'currency') !== $payment->currency) {
            return false;
        }

        $paidNow = DB::transaction(function () use ($payment) {
            $lockedPayment = Payment::whereKey($payment->id)->lockForUpdate()->first();
            if (! $lockedPayment || $lockedPayment->status === 'paid') {
                return false;
            }

            $lockedPayment->update(['status' => 'paid', 'paid_at' => now()]);

            return true;
        });

        if ($paidNow) {
            $payment->refresh()->load(['customer', 'booking.provider.user', 'booking.serviceRequest.category']);
            $service = $payment->booking->serviceRequest?->category?->name
                ?? $payment->booking->provider?->profession
                ?? 'service';
            $amount = 'GHS '.number_format((float) $payment->amount, 2);

            $this->notifications->send(
                $payment->customer,
                'Payment received',
                'Your payment of '.$amount.' for your '.$service.' booking was confirmed.',
                ['in_app', 'push', 'sms'],
                ['path' => '/payments', 'booking_id' => $payment->booking_id]
            );
            $this->notifications->send(
                $payment->booking->provider->user,
                'Payment received',
                'A payment of '.$amount.' for your '.$service.' booking was confirmed.',
                ['in_app', 'push', 'sms'],
                ['path' => '/earnings', 'booking_id' => $payment->booking_id]
            );

            try {
                Notification::send($payment->customer, new PaymentReceiptEmailNotification($payment));
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return true;
    }

    private function notifyCheckoutFailure(Payment $payment): void
    {
        $payment->loadMissing(['customer', 'booking.provider', 'booking.serviceRequest.category']);
        $service = $payment->booking->serviceRequest?->category?->name
            ?? $payment->booking->provider?->profession
            ?? 'service';

        $this->notifications->send(
            $payment->customer,
            'Checkout could not start',
            'We could not start checkout for your '.$service.' booking. Please try again.',
            ['in_app', 'push', 'sms'],
            ['path' => '/payments', 'booking_id' => $payment->booking_id]
        );
    }
}
