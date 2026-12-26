@extends('layouts.admin.admin')

@section('title', 'Review moderation | LocalPro')

@section('content')
<div class="admin-page-content admin-review-moderation">
    <div class="requests-heading">
        <div>
            <div class="eyebrow muted">TRUST & SAFETY</div>
            <h1>Review moderation</h1>
            <p>Hide reviews that violate marketplace guidelines. Hidden reviews are excluded from provider ratings.</p>
        </div>
    </div>@if(session('status'))
    <div class="flash-note">✓ {{ session('status') }}</div>@endif
    <form class="admin-search" method="GET" action="{{ route('admin.reports.index') }}">
        <input type="search" name="q" value="{{ $search }}" maxlength="100" placeholder="Search provider, customer, or review text" aria-label="Search reviews">
        <select name="status" aria-label="Filter reviews by moderation status">
            <option value="">All review statuses</option>
            @foreach(['published' => 'Published', 'hidden' => 'Hidden'] as $state => $label)
                <option value="{{ $state }}" @selected(($filters['status'] ?? '') === $state)>{{ $label }}</option>
            @endforeach
        </select>
        <select name="rating" aria-label="Filter reviews by star rating">
            <option value="">All ratings</option>
            @foreach(range(5, 1) as $rating)
                <option value="{{ $rating }}" @selected((string) ($filters['rating'] ?? '') === (string) $rating)>{{ $rating }} stars</option>
            @endforeach
        </select>
        <button class="button" type="submit">Filter</button>
        @if($search !== '' || ($filters['status'] ?? '') !== '' || ($filters['rating'] ?? '') !== '')
            <a class="button button-secondary" href="{{ route('admin.reports.index') }}">Clear</a>
        @endif
    </form>
    <div class="admin-provider-list">@forelse($reviews as $review)
        <article class="admin-provider-card">
            <div class="admin-provider-info">
                <strong>{{ str_repeat('★',$review->rating) }}{{ str_repeat('☆',5-$review->rating) }} · {{ $review->provider->user->name }}</strong>
                <span>By {{ $review->customer->name }} · {{ $review->created_at->format('M j, Y') }}</span>
                <small>{{ $review->comment ?: 'Rating only' }}</small>
            </div>
            <span class="status-pill {{ $review->status==='published'?'status-approved':'status-rejected' }}">{{ ucfirst($review->status) }}</span>
            <form method="POST" action="{{ route('admin.reviews.toggle',$review) }}">@csrf @method('PATCH')
                <button class="button review-toggle-button {{ $review->status==='published'?'is-hide':'is-publish' }}">{{ $review->status==='published'?'Hide':'Publish' }}</button>
            </form>
        </article>@empty
        <p class="admin-empty">No reviews match these filters.</p>@endforelse
    </div>
    <div class="pagination">{{ $reviews->links() }}</div>
</div>
@endsection
