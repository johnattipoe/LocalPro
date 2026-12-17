<?php

namespace App\Notifications\NewMessageEmailNotification;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class NewMessageEmailNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $senderName,
        private readonly int $serviceRequestId,
        private readonly string $body,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('New LocalPro message from '.$this->senderName)
            ->greeting('Hello '.$notifiable->name.',')
            ->line($this->senderName.' sent you a message about service request #'.$this->serviceRequestId.'.')
            ->line(Str::limit($this->body, 240))
            ->action('Read and reply', route('messages.show', $this->serviceRequestId))
            ->line('Sign in to your LocalPro account to continue the conversation.');
    }
}
