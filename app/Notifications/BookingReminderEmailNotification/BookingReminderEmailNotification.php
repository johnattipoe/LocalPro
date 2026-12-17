<?php

namespace App\Notifications\BookingReminderEmailNotification;

use App\Models\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BookingReminderEmailNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly Booking $booking)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $isProvider = $notifiable->role === 'provider';
        $serviceRequest = $this->booking->serviceRequest;
        $service = $serviceRequest?->category?->name ?? $this->booking->provider?->profession ?? 'Local service';
        $scheduledAt = $this->booking->scheduled_at?->format('M j, Y · g:i A') ?? 'as scheduled';

        return (new MailMessage)
            ->subject($isProvider ? 'Upcoming LocalPro booking reminder' : 'Reminder: your LocalPro booking is coming up')
            ->greeting('Hello '.$notifiable->name.',')
            ->line('This is a reminder about the '.$service.' service scheduled for '.$scheduledAt.'.')
            ->action(
                $isProvider ? 'Review booking' : 'View booking',
                $serviceRequest
                    ? ($isProvider
                        ? route('provider.bookings.show', $serviceRequest)
                        : route('customer.requests.show', $serviceRequest))
                    : route($isProvider ? 'provider.dashboard' : 'customer.bookings.show', $this->booking)
            )
            ->line('You can review the booking details in your LocalPro account.');
    }
}
