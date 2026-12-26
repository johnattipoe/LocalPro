<?php

namespace App\Http\Controllers\Customer\BookingController;

use App\Http\Controllers\Controller\Controller;
use App\Models\Booking;
use App\Models\GoogleCalendarConnection;
use App\Services\CalendarService\CalendarService;
use Illuminate\Http\Request;

class CalendarController extends Controller
{
    public function __construct(private CalendarService $calendar) {}

    public function sync(Request $request, Booking $booking)
    {
        abort_unless((int) $booking->customer_id === (int) $request->user()->id, 404);

        $result = $this->calendar->syncBookingToCalendar($booking, $request->user());

        if ($result['success']) {
            return back()->with('status', 'Booking synced to your Google Calendar.');
        }

        return back()->withErrors(['calendar' => $result['error'] ?? 'Calendar sync failed.']);
    }

    public function unsync(Request $request, Booking $booking)
    {
        abort_unless((int) $booking->customer_id === (int) $request->user()->id, 404);

        $result = $this->calendar->unsyncBookingFromCalendar($booking, $request->user());

        if ($result['success']) {
            return back()->with('status', 'Calendar event removed.');
        }

        return back()->withErrors(['calendar' => $result['error'] ?? 'Failed to remove calendar event.']);
    }

    public function mobileStatus(Request $request)
    {
        abort_unless($request->user()->is_active, 403, 'This account cannot use Calendar sync.');
        $connection = GoogleCalendarConnection::where('user_id', $request->user()->id)->first();
        return response()->json(['connected' => (bool) ($connection?->access_token && $connection?->refresh_token)]);
    }

    public function mobileSync(Request $request, Booking $booking)
    {
        abort_unless($request->user()->is_active, 403, 'This account cannot use Calendar sync.');
        abort_unless((int) $booking->customer_id === (int) $request->user()->id, 404);
        $result = $this->calendar->syncBookingToCalendar($booking, $request->user());

        return response()->json($result, $result['success'] ? 200 : 422);
    }

    public function mobileUnsync(Request $request, Booking $booking)
    {
        abort_unless($request->user()->is_active, 403, 'This account cannot use Calendar sync.');
        abort_unless((int) $booking->customer_id === (int) $request->user()->id, 404);
        $result = $this->calendar->unsyncBookingFromCalendar($booking, $request->user());

        return response()->json($result, $result['success'] ? 200 : 422);
    }

}
