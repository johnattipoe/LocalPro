<?php

namespace App\Services\NotificationService;

use App\Models\PushSubscription;
use GuzzleHttp\Psr7\HttpFactory;
use Http\Adapter\Guzzle7\Client as Guzzle7Client;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

class PushService
{
    public function __construct(
        private ?ClientInterface $httpClient = null,
        private ?RequestFactoryInterface $requestFactory = null,
        private ?StreamFactoryInterface $streamFactory = null,
    ) {}

    public function send(string $title, string $body, ?int $userId = null, array $pushData = []): array
    {
        $mobileResult = $this->sendMobile($title, $body, $userId, $pushData);
        $vapidPublic = config('services.push.vapid_public');
        $vapidPrivate = config('services.push.vapid_private');
        $vapidSubject = config('services.push.vapid_subject');

        if (! $vapidPublic || ! $vapidPrivate || ! $vapidSubject) {
            Log::warning('VAPID keys not configured; browser push notifications skipped.');

            return $mobileResult + ['success' => $mobileResult['failed'] === 0, 'error' => 'Browser push is not configured.'];
        }

        $query = PushSubscription::query();
        if ($userId) {
            $query->where('user_id', $userId);
        }
        $subscriptions = $query->get();

        try {
            $factory = new HttpFactory;
            $httpClient = $this->httpClient ?? Guzzle7Client::createWithConfig([
                'allow_redirects' => false,
                'connect_timeout' => 5,
                'timeout' => 10,
                'verify' => true,
            ]);
            $webPush = new WebPush(
                [
                    'VAPID' => [
                        'subject' => $vapidSubject,
                        'publicKey' => $vapidPublic,
                        'privateKey' => $vapidPrivate,
                    ],
                ],
                ['TTL' => 86400, 'urgency' => 'normal'],
                $httpClient,
                $this->requestFactory ?? $factory,
                $this->streamFactory ?? $factory,
                null,
                Log::channel(),
            );
        } catch (\Throwable $e) {
            Log::error('Push notification configuration is invalid.', [
                'exception' => $e::class,
            ]);

            return ['success' => false, 'sent' => $mobileResult['sent'], 'failed' => $mobileResult['failed']];
        }

        $sent = 0;
        $failed = 0;
        foreach ($subscriptions as $sub) {
            if (! $this->isSafeEndpoint($sub->endpoint)) {
                Log::warning('Push notification skipped for an unsafe endpoint.', [
                    'subscription_id' => $sub->id,
                ]);
                continue;
            }

            try {
                $subscription = Subscription::create([
                    'endpoint' => $sub->endpoint,
                    'keys' => [
                        'p256dh' => $this->normalizeKey($sub->p256dh_key),
                        'auth' => $this->normalizeKey($sub->auth_key),
                    ],
                    'contentEncoding' => 'aes128gcm',
                ]);
                $notificationPath = $this->safeNotificationPath($pushData['path'] ?? null);
                $payload = json_encode([
                    'title' => $title,
                    'body' => $body,
                    'icon' => '/logo/localpro-mark.png',
                    'badge' => '/logo/localpro-mark.png',
                    'url' => $notificationPath,
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
                $report = $webPush->sendOneNotification($subscription, $payload);

                if ($report->isSuccess()) {
                    $sent++;
                } elseif ($report->isSubscriptionExpired()) {
                    $sub->delete();
                } else {
                    $failed++;
                    Log::warning('Push provider rejected a notification.', [
                        'subscription_id' => $sub->id,
                        'status' => $report->getResponse()?->getStatusCode(),
                    ]);
                }
            } catch (\Throwable $e) {
                $failed++;
                Log::error('Push notification delivery failed.', [
                    'subscription_id' => $sub->id,
                    'exception' => $e::class,
                ]);
            }
        }

        return ['success' => $failed === 0 && $mobileResult['failed'] === 0, 'sent' => $sent + $mobileResult['sent'], 'failed' => $failed + $mobileResult['failed']];
    }

    private function sendMobile(string $title, string $body, ?int $userId, array $pushData = []): array
    {
        $query = DB::table('mobile_push_tokens');
        if ($userId) $query->where('user_id', $userId);
        $tokens = $query->pluck('token')->all();
        if ($tokens === []) return ['sent' => 0, 'failed' => 0];

        $sent = 0;
        $failed = 0;
        foreach (array_chunk($tokens, 100) as $batch) {
            $notificationPath = $this->safeNotificationPath($pushData['path'] ?? null);
            $messages = array_map(fn (string $token) => [
                'to' => $token, 'sound' => 'default', 'title' => $title, 'body' => $body,
                'data' => array_merge($pushData, ['path' => $notificationPath]), 'channelId' => 'localpro-updates',
            ], $batch);
            try {
                $response = Http::acceptJson()->asJson()->timeout(10)
                    ->post('https://exp.host/--/api/v2/push/send', $messages);
                if (! $response->successful()) {
                    $failed += count($batch);
                    Log::warning('Expo push request failed.', ['status' => $response->status()]);
                    continue;
                }
                foreach ((array) $response->json('data', []) as $index => $receipt) {
                    if (($receipt['status'] ?? null) === 'ok') {
                        $sent++;
                    } else {
                        $failed++;
                        if (($receipt['details']['error'] ?? null) === 'DeviceNotRegistered' && isset($batch[$index])) {
                            DB::table('mobile_push_tokens')->where('token', $batch[$index])->delete();
                        }
                    }
                }
            } catch (\Throwable $exception) {
                $failed += count($batch);
                Log::warning('Expo push delivery failed.', ['exception' => $exception::class]);
            }
        }
        return ['sent' => $sent, 'failed' => $failed];
    }

    private function safeNotificationPath(mixed $path): string
    {
        if (! is_string($path) || ! str_starts_with($path, '/') || str_starts_with($path, '//') || str_contains($path, '\\')) {
            return '/notifications';
        }

        return $path;
    }

    public function isSafeEndpoint(string $endpoint): bool
    {
        $parts = parse_url($endpoint);
        if (! is_array($parts)
            || strtolower($parts['scheme'] ?? '') !== 'https'
            || empty($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || (isset($parts['port']) && $parts['port'] !== 443)) {
            return false;
        }

        $host = strtolower(rtrim($parts['host'], '.'));
        if ($host === 'localhost' || preg_match('/\.(?:localhost|local|internal|test|invalid|lan|home)$/', $host)) {
            return false;
        }

        $ipFlags = FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return filter_var($host, FILTER_VALIDATE_IP, $ipFlags) !== false;
        }

        try {
            $records = dns_get_record($host, DNS_A | DNS_AAAA);
        } catch (\Throwable) {
            return false;
        }
        if (! is_array($records) || $records === []) {
            return false;
        }

        $hasAddress = false;
        foreach ($records as $record) {
            $address = $record['ip'] ?? $record['ipv6'] ?? null;
            if ($address === null) {
                continue;
            }

            $hasAddress = true;
            if (filter_var($address, FILTER_VALIDATE_IP, $ipFlags) === false) {
                return false;
            }
        }

        return $hasAddress;
    }

    private function normalizeKey(string $key): string
    {
        return rtrim(strtr($key, '+/', '-_'), '=');
    }
}
