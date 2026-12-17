<?php

namespace App\Notifications\PaymentReceiptEmailNotification;

use App\Models\Payment;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PaymentReceiptEmailNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly Payment $payment)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $service = $this->payment->booking?->serviceRequest?->category?->name ?? 'LocalPro service';

        return (new MailMessage)
            ->subject('Payment receipt for your LocalPro service')
            ->greeting('Hello '.$notifiable->name.',')
            ->line('We received your payment for '.$service.'.')
            ->line('Amount paid: '.$this->payment->currency.' '.$this->payment->amount)
            ->line('Payment reference: '.$this->payment->provider_reference)
            ->line('Payment date: '.$this->payment->paid_at?->format('M j, Y · g:i A'))
            ->action('View payments', route('customer.payments.index'))
            ->line('Thank you for using LocalPro.');
    }
}
