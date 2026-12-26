<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Notifications\BookingReminderEmailNotification\BookingReminderEmailNotification;
use App\Services\NotificationService\NotificationService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;
use Throwable;

class SendBookingReminders extends Command
{
    protected $signature = 'bookings:send-reminders {--hours=24 : Hours ahead to check for upcoming bookings}';

    protected $description = 'Send automated reminders for upcoming bookings';

    public function __construct(private NotificationService $notifications)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $hours = (int) $this->option('hours');
        $from = Carbon::now()->addHours($hours);
        $to = $from->copy()->addHour();

        $bookings = Booking::with(['customer', 'provider.user', 'serviceRequest.category', 'serviceRequest.provider.user'])
            ->where('scheduled_at', '>=', $from)
            ->where('scheduled_at', '<=', $to)
            ->where('status', 'accepted')
            ->whereHas('serviceRequest')
            ->whereNull('reminder_sent_at')
            ->get();

        $count = 0;
        foreach ($bookings as $booking) {
            $this->notifications->send(
                $booking->customer,
                'Upcoming booking reminder',
                'You have a booking for '.($booking->serviceRequest?->category?->name ?? 'a service').' on '.$booking->scheduled_at->format('M j, Y · g:i A').'.',
                ['in_app', 'push', 'sms']
            );
            $this->notifications->sendSms(
                $booking->provider->user,
                'Booking reminder: Your '.($booking->serviceRequest?->category?->name ?? 'service').' appointment is on '.$booking->scheduled_at->format('M j, Y g:i A').'.'
            );

            foreach ([$booking->customer, $booking->provider->user] as $recipient) {
                try {
                    Notification::send($recipient, new BookingReminderEmailNotification($booking));
                } catch (Throwable $exception) {
                    report($exception);
                }
            }

            $booking->update(['reminder_sent_at' => Carbon::now()]);
            $count++;
        }

        $this->info("Sent {$count} booking reminder(s).");

        return self::SUCCESS;
    }
}
