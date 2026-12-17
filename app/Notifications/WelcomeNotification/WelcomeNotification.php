<?php

namespace App\Notifications\WelcomeNotification;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class WelcomeNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly string $role)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $isProvider = $this->role === 'provider';

        return (new MailMessage)
            ->subject('Welcome to LocalPro')
            ->greeting('Welcome to LocalPro, '.$notifiable->name.'!')
            ->line($isProvider
                ? 'Your provider account has been created. Complete your verification so customers can find and trust your services.'
                : 'Your customer account has been created. You can now explore trusted local professionals and request services.')
            ->action($isProvider ? 'Complete your profile' : 'Explore services', $isProvider
                ? route('provider.dashboard')
                : route('services.index'))
            ->line('Thank you for joining LocalPro.');
    }
}
