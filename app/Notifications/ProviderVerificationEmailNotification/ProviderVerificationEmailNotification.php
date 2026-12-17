<?php

namespace App\Notifications\ProviderVerificationEmailNotification;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ProviderVerificationEmailNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly string $status)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $approved = $this->status === 'approved';

        return (new MailMessage)
            ->subject($approved
                ? 'Your LocalPro provider account was approved'
                : 'Update on your LocalPro provider application')
            ->greeting('Hello '.$notifiable->name.',')
            ->line($approved
                ? 'Your provider verification has been approved. You can now accept service requests on LocalPro.'
                : 'Your provider verification was not approved. Sign in to your provider dashboard to review the next steps.')
            ->action('Open provider dashboard', route('provider.dashboard'))
            ->line('Thank you for being part of LocalPro.');
    }
}
