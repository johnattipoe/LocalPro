<?php

namespace App\Http\Controllers\Admin\PayoutManagementController;

use App\Http\Controllers\Controller\Controller;
use App\Models\ProviderPayout;
use App\Services\PayoutService\PayoutService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PayoutManagementController extends Controller
{
    public function __construct(private PayoutService $payouts)
    {
    }

    public function index(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['requested', 'approved', 'rejected', 'paid'])],
        ]);
        $search = trim($filters['q'] ?? '');

        $payouts = ProviderPayout::with(['provider.user', 'requester'])
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($search !== '', function ($query) use ($search) {
                $term = '%' . $search . '%';
                $query->where(function ($query) use ($search, $term) {
                    if (ctype_digit($search)) {
                        $query->where('id', (int) $search);
                    }

                    $query->orWhere('transfer_reference', 'like', $term)
                        ->orWhereHas('provider.user', fn ($related) => $related->where('name', 'like', $term))
                        ->orWhereHas('requester', fn ($related) => $related->where('name', 'like', $term));
                });
            })
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.payouts.index', compact('payouts', 'filters', 'search'));
    }

    public function update(Request $request, ProviderPayout $payout)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['approved', 'rejected', 'paid'])],
            'transfer_reference' => ['nullable', 'string', 'max:120'],
            'admin_note' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($data['status'] === 'rejected' && empty($data['admin_note'])) {
            return back()->withErrors(['admin_note' => 'Explain why the payout request was rejected.']);
        }

        if ($data['status'] === 'paid' && empty($data['transfer_reference'])) {
            return back()->withErrors(['transfer_reference' => 'Add the external transfer reference before marking a payout as paid.']);
        }

        $this->payouts->review(
            $payout,
            $request->user(),
            $data['status'],
            $data['transfer_reference'] ?? null,
            $data['admin_note'] ?? null
        );

        return back()->with('status', 'Payout record updated. Complete any approved transfer outside LocalPro, then record its reference as paid.');
    }
}
