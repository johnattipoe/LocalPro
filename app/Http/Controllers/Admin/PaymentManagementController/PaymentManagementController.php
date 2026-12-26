<?php

namespace App\Http\Controllers\Admin\PaymentManagementController;

use App\Http\Controllers\Controller\Controller;
use App\Models\Payment;
use Illuminate\Http\Request;

class PaymentManagementController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:pending,paid,failed'],
        ]);
        $search = trim($filters['q'] ?? '');

        $payments = Payment::with(['customer','booking.provider.user','booking.serviceRequest.category'])
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($search !== '', function ($query) use ($search) {
                $term = '%' . $search . '%';
                $query->where(function ($query) use ($search, $term) {
                    if (ctype_digit($search)) {
                        $query->where('id', (int) $search);
                    }

                    $query->orWhere('provider_reference', 'like', $term)
                        ->orWhereHas('customer', fn ($related) => $related->where('name', 'like', $term))
                        ->orWhereHas('booking.provider.user', fn ($related) => $related->where('name', 'like', $term))
                        ->orWhereHas('booking.serviceRequest.category', fn ($related) => $related->where('name', 'like', $term));
                });
            })
            ->latest()
            ->paginate(20)
            ->withQueryString();
        $totals = [
            'paid' => Payment::where('status','paid')->sum('amount'),
            'pending' => Payment::where('status','pending')->sum('amount'),
            'count' => Payment::count(),
        ];
        return view('admin.payments.index', compact('payments', 'totals', 'filters', 'search'));
    }
}
