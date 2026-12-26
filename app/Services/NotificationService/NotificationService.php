<?php

namespace App\Services\NotificationService;

use App\Models\Notification;
use App\Models\User;

class NotificationService
{
    public function __construct(private SmsService $sms, private PushService $push) {}

    public function send(User $recipient, string $title, string $body, array $channels = ['in_app', 'push'], array $pushData = []): Notification
    {
        $notification = Notification::create([
            'user_id' => $recipient->id,
            'title' => $title,
            'body' => $body,
            'data' => $pushData,
        ]);

        if (in_array('sms', $channels, true)) {
            $this->sendSms($recipient, "{$title}: {$body}");
        }

        if (in_array('push', $channels, true)) {
            $this->push->send($title, $body, $recipient->id, $pushData);
        }

        return $notification;
    }

    public function sendSms(User $recipient, string $body): ?array
    {
        if (! $recipient->sms_notifications_enabled || ! $recipient->sms_consent_at || ! $recipient->phone_verified || ! $recipient->phone) {
            return null;
        }

        return $this->sms->send($recipient->phone, $body, $recipient->id);
    }
}
