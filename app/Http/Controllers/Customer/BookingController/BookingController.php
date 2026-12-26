<?php

namespace App\Http\Controllers\Customer\BookingController;

use App\Http\Controllers\Controller\Controller;
use App\Models\Booking;
use App\Services\BookingService\BookingService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BookingController extends Controller
{
    public function __construct(private BookingService $bookings) {}

    public function index(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:pending,accepted,declined,completed,cancelled'],
        ]);
        $search = trim($filters['q'] ?? '');

        $bookings = Booking::with(['serviceRequest.category', 'provider.user', 'payments', 'occurrences'])
            ->where('customer_id', $request->user()->id)
            ->whereNull('parent_booking_id')
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($search !== '', function ($query) use ($search) {
                $term = '%' . $search . '%';
                $query->where(function ($matches) use ($search, $term) {
                    if (ctype_digit($search)) {
                        $matches->where('id', (int) $search);
                    }

                    $matches->orWhereHas('provider.user', fn ($related) => $related->where('name', 'like', $term))
                        ->orWhereHas('serviceRequest', function ($related) use ($term) {
                            $related->where('description', 'like', $term)
                                ->orWhere('city', 'like', $term)
                                ->orWhereHas('category', fn ($category) => $category->where('name', 'like', $term));
                        });
                });
            })
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('customer.bookings.index', compact('bookings', 'filters', 'search'));
    }

    public function show(Request $request, Booking $booking)
    {
        abort_unless((int) $booking->customer_id === (int) $request->user()->id, 404);
        $booking->load([
            'serviceRequest.category',
            'serviceRequest.provider.user',
            'provider.user',
            'payments',
            'review',
            'occurrences',
            'parent',
        ]);

        return view('customer.bookings.show', compact('booking'));
    }

    public function setRecurrence(Request $request, Booking $booking)
    {
        abort_unless((int) $booking->customer_id === (int) $request->user()->id, 404);

        $data = $request->validate([
            'recurrence_pattern' => ['required', Rule::in(['none', 'weekly', 'monthly'])],
            'occurrence_count' => ['nullable', 'integer', 'min:1', 'max:52'],
        ]);

        $pattern = $data['recurrence_pattern'];
        $count = $pattern === 'none' ? 1 : ($data['occurrence_count'] ?? 4);

        $this->bookings->createRecurringBooking($booking, $pattern, $count);

        return back()->with('status', 'Recurring schedule updated.');
    }
}
