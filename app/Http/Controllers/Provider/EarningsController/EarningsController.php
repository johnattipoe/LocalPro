<?php

namespace App\Http\Controllers\Provider\EarningsController;

use App\Http\Controllers\Controller\Controller;
use App\Models\Payment;
use App\Models\ProviderPayout;
use App\Services\PayoutService\PayoutService;
use Illuminate\Http\Request;

class EarningsController extends Controller
{
    public function __construct(private PayoutService $payouts)
    {
    }

    public function index(Request $request)
    {
        $profile = $request->user()->providerProfile;
        abort_unless($profile,404);
        $filters = $request->validate([
            'payment_q' => ['nullable', 'string', 'max:100'],
            'payment_status' => ['nullable', 'in:pending,paid,failed'],
            'payout_status' => ['nullable', 'in:requested,approved,rejected,paid'],
        ]);
        $paymentSearch = trim($filters['payment_q'] ?? '');
        $payments = Payment::with(['customer','booking.serviceRequest'])
            ->whereHas('booking',fn($q)=>$q->where('provider_profile_id',$profile->id))
            ->when($filters['payment_status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($paymentSearch !== '', function ($query) use ($paymentSearch) {
                $term = '%' . $paymentSearch . '%';
                $query->where(function ($matches) use ($paymentSearch, $term) {
                    if (ctype_digit($paymentSearch)) {
                        $matches->where('id', (int) $paymentSearch);
                    }

                    $matches->orWhere('provider_reference', 'like', $term)
                        ->orWhereHas('customer', fn ($customer) => $customer->where('name', 'like', $term))
                        ->orWhereHas('booking.serviceRequest.category', fn ($category) => $category->where('name', 'like', $term));
                });
            })
            ->latest()->paginate(20)->withQueryString();
        $paidTotal = Payment::where('status','paid')->whereHas('booking',fn($q)=>$q->where('provider_profile_id',$profile->id))->sum('amount');
        $payoutRequests = ProviderPayout::where('provider_profile_id', $profile->id)
            ->when($filters['payout_status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->latest()->paginate(10, ['*'], 'payout_page')->withQueryString();
        $availablePayoutAmount = $this->payouts->availableAmount($profile);
        return view('provider.earnings.index', compact('payments', 'paidTotal', 'payoutRequests', 'availablePayoutAmount', 'profile', 'filters', 'paymentSearch'));
    }
}
