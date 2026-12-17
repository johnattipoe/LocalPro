<?php

namespace App\Notifications\BookingEmailNotification;

use App\Models\ServiceRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BookingEmailNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly ServiceRequest $serviceRequest,
        private readonly string $event,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $isProvider = $notifiable->role === 'provider';
        $category = $this->serviceRequest->category?->name ?? $this->serviceRequest->provider?->profession ?? 'Local service';
        $scheduledAt = ($this->serviceRequest->booking?->scheduled_at ?? $this->serviceRequest->preferred_at)
            ? ($this->serviceRequest->booking?->scheduled_at ?? $this->serviceRequest->preferred_at)->format('M j, Y · g:i A')
            : 'To be arranged';

        if ($this->event === 'cancelled') {
            $subject = $isProvider ? 'A service request was cancelled' : 'Your LocalPro booking was cancelled';
            $intro = $isProvider
                ? 'The customer cancelled the '.$category.' request.'
                : 'Your '.$category.' request has been cancelled.';
            $actionText = $isProvider ? 'View request' : 'View booking';
        } elseif ($this->event === 'details_updated' && ! $isProvider) {
            $subject = 'Your LocalPro booking details were updated';
            $intro = $this->serviceRequest->provider?->user?->name.' updated the quote or schedule for your accepted request.';
            $actionText = 'View booking';
        } elseif ($isProvider) {
            $subject = 'New LocalPro booking request';
            $intro = 'A customer submitted a '.$category.' request.';
            $actionText = 'Review request';
        } else {
            [$subject, $intro] = match ($this->event) {
                'accepted' => [
                    'Your LocalPro request was accepted',
                    $this->serviceRequest->provider?->user?->name.' accepted your '.$category.' request.',
                ],
                'declined' => [
                    'Update on your LocalPro service request',
                    $this->serviceRequest->provider?->user?->name.' could not accept your '.$category.' request.',
                ],
                'completed' => [
                    'Your LocalPro service is complete',
                    $this->serviceRequest->provider?->user?->name.' marked your '.$category.' service as complete.',
                ],
                default => [
                    'Your LocalPro booking request was sent',
                    'Your '.$category.' request was sent to '.$this->serviceRequest->provider?->user?->name.'.',
                ],
            };
            $actionText = 'View booking';
        }

        $url = $isProvider
            ? route('provider.bookings.show', $this->serviceRequest)
            : route('customer.requests.show', $this->serviceRequest);

        $mail = (new MailMessage)
            ->subject($subject)
            ->greeting('Hello '.$notifiable->name.',')
            ->line($intro)
            ->line('Service: '.$category)
            ->line($this->event === 'details_updated' ? 'Scheduled date: '.$scheduledAt : 'Preferred date: '.$scheduledAt);

        if ($this->event === 'details_updated' && $this->serviceRequest->booking?->quoted_price !== null) {
            $mail->line('Updated quote: GHS '.$this->serviceRequest->booking->quoted_price);
        }

        return $mail
            ->action($actionText, $url)
            ->line('You can review the latest details in your LocalPro account.');
    }
}
