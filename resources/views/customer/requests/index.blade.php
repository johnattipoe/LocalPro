@extends('layouts.customer-portal.customer-portal')
@section('title', 'My requests')
@section('content')
<div class="cp-page-heading"><div><span class="cp-eyebrow">{{ __('ui.my_activity') }}</span><h1>{{ __('ui.service_requests') }}</h1><p>Track requests you have sent to local professionals and follow their progress.</p></div><a class="cp-button" href="{{ route('professionals.index') }}">{{ __('ui.find_professional') }}</a></div>
<form class="cp-list-filter" method="GET" action="{{ route('customer.requests.index') }}">
    <input type="search" name="q" value="{{ $search }}" maxlength="100" placeholder="Search service, provider, or town" aria-label="Search service requests">
    <select name="status" aria-label="Filter requests by status">
        <option value="">All request statuses</option>
        @foreach(['pending' => 'Pending', 'accepted' => 'Accepted', 'declined' => 'Declined', 'completed' => 'Completed', 'cancelled' => 'Cancelled'] as $state => $label)
            <option value="{{ $state }}" @selected(($filters['status'] ?? '') === $state)>{{ $label }}</option>
        @endforeach
    </select>
    <button type="submit">Filter</button>
    @if($search !== '' || ($filters['status'] ?? '') !== '')
        <a href="{{ route('customer.requests.index') }}">Clear</a>
    @endif
</form>
<section class="cp-panel cp-list-panel cp-requests-list">@forelse($requests as $item)<a class="cp-record-row" href="{{ route('customer.requests.show', $item) }}"><span class="cp-record-icon">{{ mb_substr($item->category->name ?? 'L', 0, 1) }}</span><span class="cp-record-main"><strong>{{ $item->category->name ?? 'Service request' }}</strong><small>{{ $item->provider->user->name ?? 'Awaiting provider' }} · {{ $item->city }} · {{ $item->created_at->format('M j, Y') }} @if($item->preferred_at)· Preferred {{ $item->preferred_at->format('M j') }}@endif</small><small>{{ \Illuminate\Support\Str::limit($item->description, 110) }}</small></span><span class="cp-status cp-status-{{ str_replace('_','-', $item->status) }}">{{ ucfirst(str_replace('_',' ', $item->status)) }}</span><span class="cp-arrow">›</span></a>@empty<div class="cp-empty"><span>⌕</span><strong>Your requests will show up here</strong><p>Find a verified professional and tell them what you need.</p><a href="{{ route('professionals.index') }}">Explore local services →</a></div>@endforelse</section><div class="cp-pagination">{{ $requests->links() }}</div>
@endsection
