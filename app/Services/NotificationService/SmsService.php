<?php

namespace App\Services\NotificationService;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SmsService
{
    public function send(string $to, string $body): array
    {
        $apiKey = config('services.sms.api_key');
        $sender = config('services.sms.sender');

        if (! $apiKey || ! $sender) {
            Log::warning('Sailup SMS credentials not configured; SMS skipped.');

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

                return ['success' => false, 'error' => 'SMS API error.'];
            }

            $data = $response->json();
            $messageId = $data['messages'][0]['id'] ?? null;
            if (is_string($messageId) && $messageId !== '') {
                return ['success' => true, 'message_id' => $messageId];
            }

            Log::error('Sailup SMS API returned an invalid success response.', [
                'status' => $response->status(),
            ]);

            return ['success' => false, 'error' => 'SMS send failed.'];
        } catch (ConnectionException $exception) {
            Log::error('Sailup SMS connection failed.', ['exception' => get_class($exception)]);

            return ['success' => false, 'error' => 'SMS request failed.'];
        }
    }
}
