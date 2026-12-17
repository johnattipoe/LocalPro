<?php

namespace App\Notifications\MobileResetPasswordNotification;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MobileResetPasswordNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly string $token)
    {
    }

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $email = $notifiable->getEmailForPasswordReset();
        $webUrl = url(route('password.reset', [
            'token' => $this->token,
            'email' => $email,
        ], false));
        $mobileUrl = 'localpro://reset-password?'.http_build_query([
            'token' => $this->token,
            'email' => $email,
        ], '', '&', PHP_QUERY_RFC3986);

        return (new MailMessage)
            ->subject('Reset your LocalPro password')
            ->greeting('Hello '.$notifiable->name.',')
            ->line('We received a request to reset your LocalPro password.')
            ->action('Reset in the LocalPro app', $mobileUrl)
            ->line('If you are using a browser, [reset your password on the website]('.$webUrl.').')
            ->line('This link expires in 60 minutes. If you did not request a reset, you can ignore this email.');
    }
}
