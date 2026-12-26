@extends('layouts.admin.admin')

@section('title', 'Payment ledger | LocalPro')

@section('content')
<div class="admin-page-content"><div class="requests-heading"><div><div class="eyebrow muted">FINANCIAL ACTIVITY</div><h1>Payment ledger</h1><p>Recorded payment transactions. Online payment collection must be configured before customers can pay through LocalPro.</p></div></div><section class="admin-stats provider-stats"><article><small>RECORDED TRANSACTIONS</small><strong>{{ number_format($totals['count']) }}</strong></article><article><small>CONFIRMED PAYMENTS</small><strong>GH₵ {{ number_format($totals['paid'],2) }}</strong></article><article><small>PENDING PAYMENTS</small><strong>GH₵ {{ number_format($totals['pending'],2) }}</strong></article></section>
    <form class="admin-search" method="GET" action="{{ route('admin.payments.index') }}">
        <input type="search" name="q" value="{{ $search }}" maxlength="100" placeholder="Search customer, provider, reference, or payment ID" aria-label="Search payments">
        <select name="status" aria-label="Filter payments by status">
            <option value="">All payment statuses</option>
            @foreach(['pending', 'paid', 'failed'] as $state)
                <option value="{{ $state }}" @selected(($filters['status'] ?? '') === $state)>{{ ucfirst($state) }}</option>
            @endforeach
        </select>
        <button class="button" type="submit">Filter</button>
        @if($search !== '' || ($filters['status'] ?? '') !== '')
            <a class="button button-secondary" href="{{ route('admin.payments.index') }}">Clear</a>
        @endif
    </form>
    <section class="request-detail-card">@forelse($payments as $payment)<div class="admin-request-row"><div><strong>{{ $payment->booking->serviceRequest->category->name ?? 'Service request' }} · GH₵ {{ number_format($payment->amount,2) }}</strong><small>{{ $payment->customer->name ?? 'Customer' }} → {{ $payment->booking->provider->user->name ?? 'Unassigned provider' }} · {{ $payment->provider_reference ?: 'No provider reference' }}</small></div><span class="status-pill status-{{ $payment->status }}">{{ ucfirst($payment->status) }}</span><time>{{ $payment->created_at->format('M j, Y') }}</time></div>@empty<p class="admin-empty">No payment records match these filters.</p>@endforelse</section><div class="pagination">{{ $payments->links() }}</div></div>
@endsection
