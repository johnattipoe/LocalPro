<?php

namespace App\Notifications\SupportTicketUpdateEmailNotification;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SupportTicketUpdateEmailNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $topic,
        private readonly string $status,
        private readonly ?string $adminResponse,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $topic = ucfirst(str_replace('_', ' ', $this->topic));
        $mail = (new MailMessage)
            ->subject('LocalPro support ticket update: '.$topic)
            ->greeting('Hello,')
            ->line('Your support ticket status is now: '.str_replace('_', ' ', $this->status).'.');

        if (filled($this->adminResponse)) {
            $mail->line('Response from LocalPro Support:')->line($this->adminResponse);
        }

        $supportEmail = config('mail.from.address');
        if ($supportEmail) {
            $mail->replyTo($supportEmail, config('mail.from.name'));
        }

        return $mail->line('Thank you for contacting LocalPro Support.');
    }
}
