<?php

namespace App\Http\Controllers\Admin\BookingManagementController;

use App\Http\Controllers\Controller\Controller;
use App\Models\Booking;
use Illuminate\Http\Request;

class BookingManagementController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:pending,accepted,declined,completed,cancelled'],
        ]);
        $search = trim($filters['q'] ?? '');

        $bookings = Booking::with(['customer', 'provider.user', 'serviceRequest.category'])
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($search !== '', function ($query) use ($search) {
                $term = '%' . $search . '%';
                $query->where(function ($query) use ($search, $term) {
                    if (ctype_digit($search)) {
                        $query->where('id', (int) $search);
                    }

                    $query->orWhereHas('customer', fn ($related) => $related->where('name', 'like', $term))
                        ->orWhereHas('provider.user', fn ($related) => $related->where('name', 'like', $term))
                        ->orWhereHas('serviceRequest', function ($related) use ($term) {
                            $related->where('description', 'like', $term)
                                ->orWhere('city', 'like', $term)
                                ->orWhereHas('category', fn ($category) => $category->where('name', 'like', $term));
                        });
                });
            })
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.bookings.index', compact('bookings', 'filters', 'search'));
    }
}
