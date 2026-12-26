<?php

namespace App\Http\Controllers\Admin\ProviderApprovalController;

use App\Http\Controllers\Controller\Controller;
use App\Models\ProviderProfile;
use App\Models\ProviderVerification;
use App\Services\ProviderVerificationService\ProviderVerificationService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProviderApprovalController extends Controller
{
    public function __construct(private ProviderVerificationService $verification)
    {
    }

    public function index(Request $request)
    {
        $status = $request->query('status', 'pending');
        abort_unless(in_array($status, ['pending', 'approved', 'rejected', 'all'], true), 404);
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'account_status' => ['nullable', 'in:active,suspended'],
        ]);
        $search = trim($validated['search'] ?? '');

        $providers = ProviderProfile::with(['user', 'verifications'])
            ->withCount('verifications')
            ->when($status !== 'all', fn ($query) => $query->where('verification_status', $status))
            ->when(isset($validated['account_status']), fn ($query) => $query->whereHas(
                'user',
                fn ($userQuery) => $userQuery->where('is_active', $validated['account_status'] === 'active')
            ))
            ->when($search !== '', function ($query) use ($search) {
                $term = '%' . $search . '%';
                $query->where(function ($query) use ($term) {
                    $query->where('profession', 'like', $term)
                        ->orWhere('city', 'like', $term)
                        ->orWhere('region', 'like', $term)
                        ->orWhere('service_area', 'like', $term)
                        ->orWhereHas('user', function ($userQuery) use ($term) {
                            $userQuery->where('name', 'like', $term)
                                ->orWhere('email', 'like', $term)
                                ->orWhere('phone', 'like', $term);
                        });
                });
            })
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.providers.index.index', [
            'providers' => $providers,
            'status' => $status,
            'search' => $search,
            'accountStatus' => $validated['account_status'] ?? '',
        ]);
    }

    public function update(Request $request, ProviderProfile $provider)
    {
        if (! $provider->user()->exists()) {
            return back()->withErrors([
                'provider' => 'This provider profile is no longer linked to an account and cannot be reviewed.',
            ]);
        }

        $data = $request->validate(['verification_status' => ['required', Rule::in(['approved', 'rejected'])]]);
        $this->verification->review($provider, $request->user(), $data['verification_status']);

        return redirect()->route('admin.providers.index')
            ->with('status', $provider->user->name . ' was ' . $data['verification_status'] . '.');
    }

    public function document(ProviderVerification $verification)
    {
        abort_unless($verification->exists, 404);
        return \Illuminate\Support\Facades\Storage::disk($verification->document_disk ?: config('filesystems.default'))
            ->download($verification->document_path);
    }
}
