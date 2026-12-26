<?php

namespace App\Services\CalendarService;

use App\Models\Booking;
use App\Models\GoogleCalendarConnection;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class CalendarService
{
    public function syncBookingToCalendar(Booking $booking, User $user): array
    {
        $accessToken = $this->accessToken($user);
        if (! $accessToken) {
            return ['success' => false, 'error' => 'Connect Google Calendar in the app before syncing bookings.'];
        }
        if (! $booking->scheduled_at) {
            return ['success' => false, 'error' => 'Set an appointment time before syncing this booking.'];
        }

        try {
            $eventData = [
                'summary' => $booking->serviceRequest?->category?->name ?? 'LocalPro service booking',
                'description' => 'Booking with '.($booking->provider?->user?->name ?? 'Professional')."\nLocalPro booking #".$booking->id,
                'start' => ['dateTime' => $booking->scheduled_at->toISOString(), 'timeZone' => 'Africa/Accra'],
                'end' => ['dateTime' => $booking->scheduled_at->copy()->addHour()->toISOString(), 'timeZone' => 'Africa/Accra'],
            ];
            $eventUrl = 'https://www.googleapis.com/calendar/v3/calendars/primary/events';
            $response = $booking->external_calendar_id
                ? Http::withToken($accessToken)->patch($eventUrl.'/'.rawurlencode($booking->external_calendar_id), $eventData)
                : Http::withToken($accessToken)->post($eventUrl, $eventData);
            if ($response->status() === 404 && $booking->external_calendar_id) {
                $response = Http::withToken($accessToken)->post($eventUrl, $eventData);
            }
            if (! $response->successful()) {
                return ['success' => false, 'error' => 'Google Calendar could not save this booking. Reconnect your account and try again.'];
            }

            $eventId = $response->json('id');
            if (! is_string($eventId) || $eventId === '') {
                return ['success' => false, 'error' => 'Google Calendar did not confirm the saved booking.'];
            }
            $booking->update(['calendar_synced' => true, 'external_calendar_id' => $eventId]);

            return ['success' => true, 'event_id' => $eventId];
        } catch (\Throwable $e) {
            Log::warning('Calendar sync failed.', ['booking_id' => $booking->id, 'exception' => get_class($e)]);

            return ['success' => false, 'error' => 'Google Calendar could not save this booking. Try again.'];
        }
    }

    public function unsyncBookingFromCalendar(Booking $booking, User $user): array
    {
        $accessToken = $this->accessToken($user);

        if (! $accessToken || ! $booking->external_calendar_id) {
            return ['success' => false, 'error' => 'No calendar event to remove.'];
        }

        try {
            $eventId = $booking->external_calendar_id;

            $response = Http::withToken($accessToken)
                ->delete('https://www.googleapis.com/calendar/v3/calendars/primary/events/'.rawurlencode($eventId));

            if (! $response->successful() && $response->status() !== 404) {
                return ['success' => false, 'error' => 'Google Calendar could not remove this event. Reconnect your account and try again.'];
            }

            $booking->update([
                'calendar_synced' => false,
                'external_calendar_id' => null,
            ]);

            return ['success' => true];
        } catch (\Throwable $e) {
            Log::warning('Calendar unsync failed.', ['booking_id' => $booking->id, 'exception' => get_class($e)]);

            return ['success' => false, 'error' => 'Google Calendar could not remove this event. Try again.'];
        }
    }

    private function accessToken(User $user): ?string
    {
        $connection = GoogleCalendarConnection::where('user_id', $user->id)->first();
        if (! $connection) {
            return null;
        }
        if ($connection->access_token && $connection->expires_at?->isFuture()) {
            return $connection->access_token;
        }
        if (! $connection->refresh_token || ! config('services.google.client_id') || ! config('services.google.client_secret')) {
            return null;
        }

        $response = Http::asForm()->post('https://oauth2.googleapis.com/token', [
            'client_id' => config('services.google.client_id'),
            'client_secret' => config('services.google.client_secret'),
            'refresh_token' => $connection->refresh_token,
            'grant_type' => 'refresh_token',
        ]);
        $newAccessToken = $response->json('access_token');
        if (! $response->successful() || ! is_string($newAccessToken) || $newAccessToken === '') {
            return null;
        }

        $connection->forceFill([
            'access_token' => $newAccessToken,
            'expires_at' => now()->addSeconds(max(60, (int) $response->json('expires_in', 3600))),
        ])->save();

        return $newAccessToken;
    }

}
