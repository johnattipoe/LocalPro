<?php

namespace App\Services\NotificationService;

use App\Models\SmsDelivery;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SmsService
{
    public function send(string $to, string $body, ?int $recipientId = null): array
    {
        $apiKey = config('services.sms.api_key');
        $sender = config('services.sms.sender');

        if (! $apiKey || ! $sender) {
            Log::warning('Sailup SMS credentials not configured; SMS skipped.');
            $this->recordDelivery($recipientId, null, 'failed', 'configuration_missing');

            return ['success' => false, 'error' => 'SMS not configured.'];
        }

        try {
            $response = Http::acceptJson()
                ->withToken($apiKey)
                ->timeout(15)
                ->post('https://api.sailup.io/v1/sms/', [
                    'from' => $sender,
                    'to' => [$to],
                    'body' => $body,
                ]);

            if (! $response->successful()) {
                Log::error('Sailup SMS API returned an unsuccessful HTTP status.', [
                    'status' => $response->status(),
                ]);
                $this->recordDelivery($recipientId, null, 'failed', 'provider_rejected');

                return ['success' => false, 'error' => 'SMS API error.'];
            }

            $data = $response->json();
            $message = data_get($data, 'messages.0');
            $messageId = is_array($message) ? ($message['id'] ?? null) : null;
            if (is_string($messageId) && $messageId !== '') {
                $status = is_array($message)
                    ? strtolower((string) ($message['delivery_status'] ?? $message['status'] ?? 'queued'))
                    : 'queued';
                if (! in_array($status, ['pending', 'queued', 'sent', 'delivered', 'failed', 'rejected', 'undelivered'], true)) {
                    $status = 'queued';
                }
                $this->recordDelivery($recipientId, $messageId, $status, null);

                return ['success' => true, 'message_id' => $messageId];
            }

            Log::error('Sailup SMS API returned an invalid success response.', [
                'status' => $response->status(),
            ]);
            $this->recordDelivery($recipientId, null, 'failed', 'invalid_provider_response');

            return ['success' => false, 'error' => 'SMS send failed.'];
        } catch (ConnectionException $exception) {
            Log::error('Sailup SMS connection failed.', ['exception' => get_class($exception)]);
            $this->recordDelivery($recipientId, null, 'failed', 'connection_failed');

            return ['success' => false, 'error' => 'SMS request failed.'];
        }
    }

    private function recordDelivery(?int $recipientId, ?string $messageId, string $status, ?string $errorCode): void
    {
        if (! $recipientId) {
            return;
        }

        SmsDelivery::create([
            'user_id' => $recipientId,
            'provider' => 'sailup',
            'provider_message_id' => $messageId,
            'status' => $status,
            'error_code' => $errorCode,
            'submitted_at' => $messageId ? now() : null,
            'delivery_updated_at' => now(),
        ]);
    }
}
